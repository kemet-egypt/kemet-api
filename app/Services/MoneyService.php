<?php

namespace App\Services;

use App\Models\User;
use App\Support\Access;
use App\Support\Notify;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Money for partners: what they have earned, what is still pending, and withdrawals.
// Only trips that were actually paid count. The platform fee is kept by Kemet.
class MoneyService
{
    // my_balance(): available, pending, withdrawn, requested and the minimum withdrawal.
    public function balance(User $user): array
    {
        $partnerId = Access::partnerId($user);
        $min = (float) (Settings::get('payouts')['min_withdrawal'] ?? 20);
        if (! $partnerId) {
            return ['available' => 0, 'pending' => 0, 'withdrawn' => 0, 'requested' => 0, 'min' => $min];
        }

        $rows = DB::table('bookings as b')
            ->join('listings as l', 'l.id', '=', 'b.listing_id')
            ->leftJoin('orders as o', 'o.id', '=', 'b.order_id')
            ->where('l.partner_id', $partnerId)->where('o.status', 'paid')
            ->get(['b.status', 'b.total_usd', 'b.platform_fee_usd']);

        $net = fn ($r) => (float) $r->total_usd - (float) ($r->platform_fee_usd ?? 0);
        $available = $rows->where('status', 'done')->sum($net);
        $pending = $rows->where('status', 'confirmed')->sum($net);

        $wd = DB::table('withdrawals')->where('partner_id', $partnerId)->get(['status', 'amount_usd']);
        $requested = (float) $wd->whereIn('status', ['requested', 'approved'])->sum('amount_usd');
        $paid = (float) $wd->where('status', 'paid')->sum('amount_usd');

        return [
            'available' => round(max($available - $requested - $paid, 0), 2),
            'pending' => round($pending, 2),
            'withdrawn' => round($paid, 2),
            'requested' => round($requested, 2),
            'min' => $min,
        ];
    }

    // my_partner_payouts(): every booking of this partner with what it earned them.
    public function payouts(User $user): array
    {
        $partnerId = Access::partnerId($user);
        if (! $partnerId) {
            return [];
        }

        return DB::table('bookings as b')
            ->join('listings as l', 'l.id', '=', 'b.listing_id')
            ->leftJoin('orders as o', 'o.id', '=', 'b.order_id')
            ->where('l.partner_id', $partnerId)
            ->orderByDesc('b.starts_at')->limit(200)
            ->get(['b.id', 'l.title', 'b.starts_at', 'b.total_usd', 'b.platform_fee_usd',
                'b.status', 'o.status as order_status',
                DB::raw('b.total_usd - coalesce(b.platform_fee_usd, 0) as net_usd')])
            ->map(fn ($r) => (array) $r)->all();
    }

    // my_price_lock(): is the partner (or everybody) blocked from changing prices?
    public function priceLock(User $user): array
    {
        return [
            'global' => (bool) (Settings::get('pricing')['lock_all'] ?? false),
            'partner' => (bool) DB::table('partners')->where('user_id', $user->id)->value('price_locked'),
        ];
    }

    // request_withdrawal(p_amount, p_method, p_name, p_number, p_bank)
    public function requestWithdrawal(User $user, $amount, ?string $method, ?string $name, ?string $number, ?string $bank = null): string
    {
        $partnerId = DB::table('partners')->where('user_id', $user->id)->where('status', 'approved')->value('id');
        abort_if(! $partnerId, 403, 'Only approved partners can withdraw');
        abort_if(! in_array($method, ['vodafone_cash', 'instapay', 'bank'], true), 422, 'Choose Vodafone Cash, InstaPay or bank account');
        abort_if(trim((string) $name) === '' || trim((string) $number) === '', 422, 'Enter the account name and number');

        $num = preg_replace('/[\s-]/', '', trim((string) $number));
        if ($method === 'vodafone_cash') {
            abort_unless(preg_match('/^(\+?20|0)?1[0-9]{9}$/', $num), 422, 'Enter a valid Egyptian mobile number');
        }
        abort_if($method === 'bank' && trim((string) $bank) === '', 422, 'Enter the bank name');
        abort_if(strlen($num) < 6, 422, 'Account number is too short');

        $bal = $this->balance($user);
        $amount = (float) $amount;
        abort_if($amount < $bal['min'], 422, 'The minimum withdrawal is $'.$bal['min']);
        abort_if($amount > $bal['available'], 422, 'Amount is above your available balance');
        abort_if(DB::table('withdrawals')->where('partner_id', $partnerId)->whereIn('status', ['requested', 'approved'])->exists(), 422, 'You already have a withdrawal in progress');

        $id = (string) Str::uuid();
        DB::table('withdrawals')->insert([
            'id' => $id,
            'partner_id' => $partnerId,
            'user_id' => $user->id,
            'amount_usd' => round($amount, 2),
            'method' => $method,
            'account_name' => mb_substr(trim((string) $name), 0, 120),
            'account_number' => mb_substr($num, 0, 64),
            'bank_name' => trim((string) $bank) === '' ? null : mb_substr(trim((string) $bank), 0, 120),
            'status' => 'requested',
            'created_at' => now(),
        ]);
        Notify::to($user->id, 'Withdrawal requested', '$'.round($amount, 2).' is waiting for review.', 'partner-dashboard.html');

        foreach (DB::table('profiles')->where('role', 'admin')->pluck('id') as $adminId) {
            Notify::to($adminId, 'Withdrawal request', '$'.round($amount, 2).' via '.$method, 'admin/index.html');
        }

        return $id;
    }

    // request_refund(p_order): the tourist asks to cancel a paid order. The share follows
    // the published policy: 48 hours or more before the start is a full refund, 24 to 48
    // hours is half, under 24 hours is nothing.
    public function requestRefund(User $user, string $orderId): array
    {
        $o = DB::table('orders')->where('id', $orderId)->where('tourist_id', $user->id)->first();
        abort_if(! $o, 404, 'Order not found');
        abort_if($o->status !== 'paid', 422, 'Only a paid order can be refunded');
        abort_if(DB::table('refund_requests')->where('order_id', $orderId)->where('status', '!=', 'rejected')->exists(),
            422, 'A refund was already requested for this order');

        $first = DB::table('bookings')->where('order_id', $orderId)->whereIn('status', ['requested', 'confirmed'])->min('starts_at');
        abort_if(! $first, 422, 'Nothing left to cancel on this order');

        $hours = (strtotime($first) - time()) / 3600;
        $pct = $hours >= 48 ? 100 : ($hours >= 24 ? 50 : 0);
        $amount = round((float) $o->subtotal_usd * $pct / 100 + ($pct === 100 ? (float) $o->fee_usd : 0), 2);

        $id = (string) Str::uuid();
        DB::table('refund_requests')->insert([
            'id' => $id, 'order_id' => $orderId, 'tourist_id' => $user->id,
            'refund_pct' => $pct, 'refund_usd' => $amount, 'status' => 'pending', 'created_at' => now(),
        ]);
        DB::table('bookings')->where('order_id', $orderId)->whereIn('status', ['requested', 'confirmed'])
            ->update(['status' => 'cancelled']);
        Notify::to($user->id, 'Refund requested for '.$o->invoice_no,
            $pct.'% refund under the cancellation policy. We will process it and confirm.', 'account.html');

        return ['refund_id' => $id, 'pct' => $pct, 'refund_usd' => $amount];
    }
}
