<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Support\SignupCode;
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
    private const OTP_MINUTES = SignupCode::MINUTES;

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

        $code = SignupCode::issue($user->id, $user->email)['code'];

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

        if (! $row) {
            // No live code: either it expired, or a newer one was sent and replaced it.
            return response()->json([
                'message' => 'That code has expired or was replaced by a newer one. Send a new code and use the newest email.',
                'code' => 'code_expired',
            ], 422);
        }

        if (! hash_equals($row->code, hash('sha256', $this->codeDigits((string) $data['token'])))) {
            return response()->json([
                'message' => 'That code is not right. Only the newest code works, so use the last email you received.',
                'code' => 'code_mismatch',
            ], 422);
        }

        DB::table('email_otps')->where('id', $row->id)->update(['consumed_at' => now()]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return response()->json([
            'token' => $this->issueToken($user),
            'user' => $this->publicUser($user->fresh()),
        ]);
    }

    // A code typed on an Arabic keyboard arrives as ٨٥٩٦٦٦, and autofill sometimes adds a space or a
    // dash. The stored hash is over plain digits, so anything else is turned into plain digits first.
    private function codeDigits(string $raw): string
    {
        $map = [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ];

        return preg_replace('/[^0-9]/', '', strtr($raw, $map)) ?? '';
    }

    public function resendOtp(Request $request)
    {
        $data = $request->validate(['email' => 'required|email']);
        $user = User::where('email', strtolower(trim($data['email'])))->first();
        if ($user && ! $user->email_verified_at) {
            SignupCode::issue($user->id, $user->email);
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
