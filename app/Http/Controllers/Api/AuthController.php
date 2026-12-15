<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// Sign up, the emailed code, sign in and sign out.
//
// How a signup works:
//   1. POST /auth/register creates the account with the password hashed and a profile row.
//   2. We email a six digit code and keep only its hash in email_otps.
//   3. POST /auth/verify-otp checks the code, marks the email as confirmed and hands back
//      a login token. The browser keeps that token and sends it as "Authorization: Bearer".
// Sign in does the same last step after checking the password.
class AuthController extends Controller
{
    private const TOKEN_DAYS = 30;
    private const OTP_MINUTES = 15;

    public function register(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:6|max:100',
            'full_name' => 'nullable|string|max:120',
            'first_name' => 'nullable|string|max:60',
            'last_name' => 'nullable|string|max:60',
            'phone' => 'nullable|string|max:40',
            'country' => 'nullable|string|max:2',
            'role' => 'nullable|in:tourist,partner',
            'captcha_token' => 'nullable|string',
        ]);

        if ($this->captchaFails($data['captcha_token'] ?? null)) {
            return response()->json(['message' => 'Captcha check failed, please try again'], 422);
        }

        $email = strtolower(trim($data['email']));
        if (User::where('email', $email)->exists()) {
            return response()->json(['message' => 'That email already has an account'], 422);
        }

        $user = User::create([
            'id' => (string) Str::uuid(),
            'email' => $email,
            'password' => Hash::make($data['password']),
        ]);

        // The profile row holds the name, phone and role. Same columns as before.
        DB::table('profiles')->insert([
            'id' => $user->id,
            'email' => $email,
            'full_name' => $data['full_name'] ?? trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')),
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'country' => $data['country'] ?? null,
            'role' => $data['role'] ?? 'tourist',
            'created_at' => now(),
        ]);

        $code = $this->newCode($user);

        return response()->json([
            'user' => $this->publicUser($user),
            'needs_verification' => true,
            'debug_code' => app()->environment('local') ? $code : null,
        ], 201);
    }

    public function verifyOtp(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
        ]);

        $user = User::where('email', strtolower(trim($data['email'])))->first();
        if (! $user) {
            return response()->json(['message' => 'Code is not valid'], 422);
        }

        $row = DB::table('email_otps')
            ->where('user_id', $user->id)
            ->where('purpose', 'signup')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('created_at')
            ->first();

        if (! $row || ! hash_equals($row->code, hash('sha256', trim($data['token'])))) {
            return response()->json(['message' => 'Code is not valid or has expired'], 422);
        }

        DB::table('email_otps')->where('id', $row->id)->update(['consumed_at' => now()]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return response()->json([
            'token' => $this->issueToken($user),
            'user' => $this->publicUser($user->fresh()),
        ]);
    }

    public function resendOtp(Request $request)
    {
        $data = $request->validate(['email' => 'required|email']);
        $user = User::where('email', strtolower(trim($data['email'])))->first();
        if ($user && ! $user->email_verified_at) {
            $this->newCode($user);
        }

        // Always the same answer, so nobody can use this page to find out who has an account.
        return response()->json(['sent' => true]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'captcha_token' => 'nullable|string',
        ]);

        if ($this->captchaFails($data['captcha_token'] ?? null)) {
            return response()->json(['message' => 'Captcha check failed, please try again'], 422);
        }

        $user = User::where('email', strtolower(trim($data['email'])))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Wrong email or password'], 401);
        }
        if (! $user->email_verified_at) {
            return response()->json(['message' => 'Please confirm your email first', 'needs_verification' => true], 403);
        }

        return response()->json([
            'token' => $this->issueToken($user),
            'user' => $this->publicUser($user),
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->bearerToken();
        if ($token) {
            ApiToken::where('token_hash', hash('sha256', $token))->delete();
        }

        return response()->json(['signed_out' => true]);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['user' => null, 'profile' => null]);
        }

        return response()->json([
            'user' => $this->publicUser($user),
            'profile' => DB::table('profiles')->where('id', $user->id)->first(),
        ]);
    }

    // The browser only needs id, email and whether the address is confirmed.
    private function publicUser(User $user): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
        ];
    }

    private function issueToken(User $user): string
    {
        $plain = Str::random(64);
        ApiToken::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plain),
            'name' => 'web',
            'expires_at' => now()->addDays(self::TOKEN_DAYS),
            'created_at' => now(),
        ]);

        return $plain;
    }

    // Makes a six digit code, stores its hash, and emails it to the user.
    private function newCode(User $user): string
    {
        $code = (string) random_int(100000, 999999);
        DB::table('email_otps')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'code' => hash('sha256', $code),
            'purpose' => 'signup',
            'expires_at' => now()->addMinutes(self::OTP_MINUTES),
            'created_at' => now(),
        ]);

        try {
            Mail::raw(
                "Your Kemet confirmation code is $code. It works for ".self::OTP_MINUTES." minutes.",
                fn ($m) => $m->to($user->email)->subject('Kemet: confirm your email')
            );
        } catch (\Throwable $e) {
            report($e);   // a mail problem must not block the signup
        }

        return $code;
    }

    // Cloudflare Turnstile. When no secret key is configured (local development) the check
    // is skipped instead of pretending it passed.
    private function captchaFails(?string $token): bool
    {
        $secret = config('services.turnstile.secret');
        if (! $secret) {
            return false;
        }
        if (! $token) {
            return true;
        }

        $res = Http::asForm()->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'secret' => $secret,
            'response' => $token,
        ]);

        return ! ($res->json('success') ?? false);
    }
}
