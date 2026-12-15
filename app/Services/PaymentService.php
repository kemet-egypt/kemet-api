<?php

namespace App\Services;

use App\Models\User;
use App\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Card payments through Paymob, and the one function that actually records a payment.
//
// The flow, in the order it happens:
//   1. The site asks for a payment (start()): we create a payment_attempts row with the amount
//      in piastres, taken from the order in the database, never from the browser.
//   2. We ask Paymob for a payment intention and send the guest to their hosted checkout.
//   3. Paymob calls our hook (webhook()) when the card is charged. We verify their signature,
//      check the amount and currency against the attempt we created, and only then call
//      record() to mark the order paid.
//
// TEST MODE: while PAYMOB_MOCK is set the code stops after step 1 and sends the guest straight
// back to the invoice. Nothing is charged and no Paymob account is involved. That is how the
// whole path can be shown without a real card, and it is switched off by removing the variable.
class PaymentService
{
    // The fields Paymob signs, in their order. The signature covers exactly these, so the list
    // has to stay in this order or every callback is rejected.
    private const SIGNED = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction', 'id',
        'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
        'is_voided', 'order.id', 'owner', 'pending', 'source_data.pan', 'source_data.sub_type',
        'source_data.type', 'success',
    ];

    private function cfg(string $key, $default = null)
    {
        return config('services.paymob.'.$key, $default);
    }

    private function configured(): bool
    {
        return (bool) ($this->cfg('secret') && $this->cfg('public') && $this->cfg('integration') && $this->cfg('hmac'));
    }

    private function mock(): bool
    {
        return $this->cfg('mock') === 'kemet-test-only-7731';
    }

    // POST /api/pay/paymob: start a card payment for one of the caller's own orders.
    public function start(User $user, string $orderId, ?string $fromOrigin = null): array
    {
        $order = DB::table('orders')->where('id', $orderId)->where('tourist_id', $user->id)
            ->first(['id', 'invoice_no', 'status', 'total_usd']);
        abort_if(! $order, 404, 'Order not found');
        abort_if($order->status !== 'awaiting_payment', 409, 'This order is not waiting for payment');

        if (! $this->mock() && ! $this->configured()) {
            return ['configured' => false, 'message' => 'Card payment is not activated yet'];
        }

        $currency = strtoupper((string) $this->cfg('currency', 'EGP'));
        $rates = (array) (DB::table('platform_settings')->where('key', 'fx')->value('value') ? json_decode(DB::table('platform_settings')->where('key', 'fx')->value('value'), true) : []);
        $rate = (float) ($rates['rates'][$currency] ?? 0);
        abort_if($rate <= 0, 500, 'Currency not supported');

        // Paymob counts in piastres (100 per pound), so the amount is the order total in USD
        // turned into the local currency and then into the smallest unit.
        $cents = (int) round(((float) $order->total_usd) * $rate * 100);

        $attemptId = (string) Str::uuid();
        DB::table('payment_attempts')->insert([
            'id' => $attemptId,
            'order_id' => $order->id,
            'tourist_id' => $user->id,
            'amount_cents' => $cents,
            'currency' => $currency,
            'status' => 'created',
            'created_at' => now(),
        ]);

        // Where the guest goes back to: the site they came from when it is one of ours (the live
        // site or the test copy), otherwise the configured site.
        $site = rtrim((string) config('app.site_url'), '/');
        $origin = rtrim((string) $fromOrigin, '/');
        if ($origin && in_array($origin, (array) config('app.site_origins', []), true)) {
            $site = $origin;
        }
        $back = $site.'/invoice.html?oid='.$order->id.'&paid=1';

        if ($this->mock()) {
            // Test mode: nothing leaves the server. The attempt is recorded as paid with a
            // made-up transaction id, so the order moves to paid exactly as a real card would
            // move it, and the guest lands back on the invoice that now says paid.
            $this->record($attemptId, 'mock-'.$attemptId, true);

            return ['configured' => true, 'mock' => true, 'attempt' => $attemptId,
                'amount_cents' => $cents, 'currency' => $currency, 'checkout_url' => $back];
        }

        $profile = DB::table('profiles')->where('id', $user->id)->first(['full_name', 'phone']);
        $name = trim((string) ($profile->full_name ?? '')) ?: (string) $user->email;
        $parts = preg_split('/\s+/', $name) ?: ['Guest'];
        $base = rtrim((string) $this->cfg('base', 'https://accept.paymob.com'), '/');

        $res = \Illuminate\Support\Facades\Http::withToken((string) $this->cfg('secret'))
            ->acceptJson()->post($base.'/v1/intention/', [
                'amount' => $cents,
                'currency' => $currency,
                'payment_methods' => [(int) $this->cfg('integration')],
                'items' => [[
                    'name' => 'Kemet booking '.$order->invoice_no,
                    'amount' => $cents,
                    'description' => 'Travel services',
                    'quantity' => 1,
                ]],
                'billing_data' => [
                    'first_name' => $parts[0] ?: 'Guest',
                    'last_name' => implode(' ', array_slice($parts, 1)) ?: 'NA',
                    'email' => $user->email,
                    'phone_number' => $profile->phone ?? 'NA',
                    'street' => 'NA', 'building' => 'NA', 'floor' => 'NA', 'apartment' => 'NA',
                    'city' => 'NA', 'country' => 'EGY', 'state' => 'NA',
                ],
                'special_reference' => $attemptId,
                'extras' => ['attempt' => $attemptId],
                'notification_url' => rtrim((string) config('app.url'), '/').'/api/pay/paymob/hook',
                'redirection_url' => $back,
            ]);

        $body = $res->json() ?: [];
        if (! $res->successful() || empty($body['client_secret'])) {
            DB::table('payment_attempts')->where('id', $attemptId)->update(['status' => 'failed']);
            abort(502, 'The payment provider refused the request');
        }

        return ['configured' => true, 'checkout_url' => $base.'/unifiedcheckout/?publicKey='
            .urlencode((string) $this->cfg('public')).'&clientSecret='.urlencode((string) $body['client_secret'])];
    }

    // POST /api/pay/paymob/hook: Paymob tells us how the payment ended.
    public function webhook(array $payload, string $given): array
    {
        $obj = $payload['obj'] ?? null;
        abort_if(! is_array($obj), 400, 'No transaction in the body');
        abort_unless($this->signatureMatches($obj, $given), 401, 'Bad signature');

        $attempt = (string) ($obj['order']['merchant_order_id'] ?? '');
        if (! preg_match('/^[0-9a-f-]{36}$/', $attempt)) {
            return ['ok' => true, 'ignored' => 'no reference'];
        }

        $row = DB::table('payment_attempts')->where('id', $attempt)->first(['id', 'amount_cents', 'currency']);
        if (! $row) {
            return ['ok' => true, 'ignored' => 'unknown attempt'];
        }

        // Paid only when Paymob says so, for the amount and currency we asked for, and nothing
        // about the transaction says it was voided, refunded or errored.
        $ok = ($obj['success'] ?? false) === true
            && ($obj['pending'] ?? false) !== true
            && ($obj['error_occured'] ?? false) !== true
            && empty($obj['is_voided']) && empty($obj['is_refunded'])
            && (int) ($obj['amount_cents'] ?? 0) === (int) $row->amount_cents
            && strtoupper((string) ($obj['currency'] ?? '')) === strtoupper((string) $row->currency);

        return ['ok' => true, 'result' => $this->record($row->id, (string) ($obj['id'] ?? ''), $ok)];
    }

    // The old database function record_card_payment, now in PHP. It runs in one transaction and
    // locks the attempt and the order, so two callbacks arriving together cannot both mark it paid.
    public function record(string $attemptId, string $txn, bool $success): string
    {
        return DB::transaction(function () use ($attemptId, $txn, $success) {
            $attempt = DB::table('payment_attempts')->where('id', $attemptId)->lockForUpdate()->first();
            if (! $attempt) {
                return 'unknown_attempt';
            }
            if ($attempt->provider_txn_id && $attempt->provider_txn_id === $txn && $attempt->status === 'paid') {
                return 'duplicate';
            }

            $order = DB::table('orders')->where('id', $attempt->order_id)->lockForUpdate()->first();

            if (! $success) {
                DB::table('payment_attempts')->where('id', $attempt->id)->where('status', 'created')
                    ->update(['status' => 'failed']);

                return 'failed';
            }

            DB::table('payment_attempts')->where('id', $attempt->id)
                ->update(['status' => 'paid', 'provider_txn_id' => $txn]);

            if ($order && $order->status === 'awaiting_payment') {
                DB::table('orders')->where('id', $order->id)->update([
                    'status' => 'paid', 'payment_provider' => 'paymob', 'payment_ref' => $txn,
                ]);
                Notify::to($order->tourist_id, 'Payment received for '.$order->invoice_no, '', 'account.html');

                return 'paid';
            }

            return 'order_not_awaiting';
        });
    }

    // Paymob signs a fixed list of fields joined together. A missing field is written as an
    // empty string or the word null; their documentation does not say which, so both are tried.
    private function signatureMatches(array $obj, string $given): bool
    {
        $secret = (string) $this->cfg('hmac');
        $given = strtolower(trim($given));
        if ($secret === '' || $given === '') {
            return false;
        }
        foreach (['', 'null'] as $null) {
            $parts = [];
            foreach (self::SIGNED as $field) {
                $value = $obj;
                foreach (explode('.', $field) as $key) {
                    $value = is_array($value) && array_key_exists($key, $value) ? $value[$key] : null;
                }
                $parts[] = $value === null ? $null : (is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
            }
            if (hash_equals(hash_hmac('sha512', implode('', $parts), $secret), $given)) {
                return true;
            }
        }

        return false;
    }
}
