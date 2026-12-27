<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// The six digit code someone types to confirm their email address.
//
// One place makes every code, whether the person asked for it themselves (the "resend"
// button) or an admin issued it from the console. Only the hash is stored, so an old code
// cannot be read back out of the database.
//
// The reply says whether a real mail account is connected. While the mail settings still
// point at the "log" mailer, nothing is delivered, so the admin console shows the code it
// just made and the person reads it out. That is also what makes a live demo safe when the
// person signing up in front of you has no working email at that moment.
class SignupCode
{
    public const MINUTES = 15;

    // Makes a code, stores its hash, tries to email it, and hands the plain code back to
    // whoever asked (the signup call, or the admin console).
    public static function issue(string $userId, ?string $email): array
    {
        $code = (string) random_int(100000, 999999);
        $id = (string) Str::uuid();

        DB::table('email_otps')->insert([
            'id' => $id,
            'user_id' => $userId,
            'code' => hash('sha256', $code),
            'purpose' => 'signup',
            'expires_at' => now()->addMinutes(self::MINUTES),
            'created_at' => now(),
        ]);

        // Only the newest code works. Marking the older ones used here means an email that is still
        // sitting in the inbox cannot be typed later and fail with a message that blames the person.
        DB::table('email_otps')
            ->where('user_id', $userId)
            ->where('purpose', 'signup')
            ->whereNull('consumed_at')
            ->where('id', '<>', $id)
            ->update(['consumed_at' => now()]);

        $sent = false;
        if ($email) {
            // Render's free web services block outbound SMTP ports, so the code goes out over
            // Brevo's HTTPS API when a key is configured. SMTP stays as the fallback for a host
            // that allows it (and for local development, where the log mailer is used).
            $brevoKey = config('services.brevo.key');
            if ($brevoKey) {
                try {
                    $res = Http::withHeaders([
                        'api-key' => $brevoKey,
                        'accept' => 'application/json',
                        'content-type' => 'application/json',
                    ])->post('https://api.brevo.com/v3/smtp/email', [
                        'sender' => [
                            'name' => config('app.name', 'Kemet'),
                            'email' => config('services.brevo.sender') ?: config('mail.from.address'),
                        ],
                        'to' => [['email' => $email]],
                        'subject' => 'Kemet: confirm your email',
                        'textContent' => "Your Kemet confirmation code is $code. It works for ".self::MINUTES.' minutes.',
                    ]);
                    $sent = $res->successful();
                    if (! $sent) {
                        report(new \RuntimeException('Brevo send failed: '.$res->status().' '.substr($res->body(), 0, 300)));
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            } else {
            try {
                Mail::raw(
                    "Your Kemet confirmation code is $code. It works for ".self::MINUTES.' minutes.',
                    fn ($m) => $m->to($email)->subject('Kemet: confirm your email')
                );
                // The "log" mailer writes to the server log instead of sending anything.
                $sent = config('mail.default') !== 'log';
            } catch (\Throwable $e) {
                report($e);   // a mail problem must never block the signup
            }
            }
        }

        return ['code' => $code, 'sent' => $sent, 'minutes' => self::MINUTES];
    }
}
