<?php

namespace App\Services;

use App\Models\User;
use App\Support\Access;
use App\Support\Notify;
use App\Support\SignupCode;
use Illuminate\Support\Facades\DB;

// The admin console: the numbers on the dashboard, and the decisions only an admin makes
// (refunds, withdrawals, hiding a review, setting the booking windows). Every method starts
// by checking the caller really is an admin.
class AdminService
{
    private function onlyAdmin(User $user): void
    {
        abort_unless(Access::isAdmin($user), 403, 'Admins only');
    }

    // admin_stats(p_days): the funnel, the money and the daily line for the dashboard.
    public function stats(User $user, ?int $days = 30): array
    {
        $this->onlyAdmin($user);
        $d = max(1, min((int) ($days ?: 30), 365));
        $since = now()->subDays($d);

        $bookings = DB::table('bookings as b')->leftJoin('orders as o', 'o.id', '=', 'b.order_id')
            ->where('b.created_at', '>=', $since)
            ->get(['b.status', 'b.total_usd', 'b.platform_fee_usd', 'o.status as order_status']);

        $count = fn (callable $f) => $bookings->filter($f)->count();

        $revenue = DB::table('bookings as b')->join('orders as o', 'o.id', '=', 'b.order_id')
            ->where('o.status', 'paid')->whereIn('b.status', ['confirmed', 'done'])
            ->where('b.created_at', '>=', $since)
            ->selectRaw('coalesce(sum(b.total_usd),0) as gross, coalesce(sum(b.platform_fee_usd),0) as fees')->first();

        // One row per day for the last $d days, including days with no bookings.
        $daily = [];
        $rows = DB::table('bookings as b')->where('b.created_at', '>=', $since)
            ->selectRaw("to_char(b.created_at::date, 'YYYY-MM-DD') as day, count(*) as bookings,
                         coalesce(sum(b.total_usd) filter (where b.status in ('confirmed','done')),0) as revenue")
            ->groupByRaw("b.created_at::date")->get()->keyBy('day');
        for ($i = $d - 1; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $daily[] = ['day' => $day, 'bookings' => (int) ($rows[$day]->bookings ?? 0), 'revenue' => (float) ($rows[$day]->revenue ?? 0)];
        }

        $topListings = DB::table('bookings as b')->join('listings as l', 'l.id', '=', 'b.listing_id')
            ->where('b.created_at', '>=', $since)->groupBy('l.id', 'l.title', 'l.city')
            ->orderByRaw('count(*) desc')->limit(5)
            ->get(['l.title', 'l.city', DB::raw('count(*) as bookings')])->map(fn ($r) => (array) $r)->all();

        $topCities = DB::table('bookings as b')->join('listings as l', 'l.id', '=', 'b.listing_id')
            ->where('b.created_at', '>=', $since)->groupBy('l.city')->orderByRaw('count(*) desc')->limit(5)
            ->get([DB::raw("coalesce(l.city,'-') as city"), DB::raw('count(*) as bookings')])->map(fn ($r) => (array) $r)->all();

        return [
            'days' => $d,
            'funnel' => [
                'requested' => $bookings->count(),
                'accepted' => $count(fn ($b) => in_array($b->status, ['confirmed', 'done'], true)),
                'paid' => $count(fn ($b) => in_array($b->status, ['confirmed', 'done'], true) && $b->order_status === 'paid'),
                'done' => $count(fn ($b) => $b->status === 'done'),
                'declined' => $count(fn ($b) => $b->status === 'declined'),
                'cancelled' => $count(fn ($b) => $b->status === 'cancelled'),
                'expired' => $count(fn ($b) => $b->status === 'expired'),
            ],
            'revenue' => ['gross' => (float) ($revenue->gross ?? 0), 'fees' => (float) ($revenue->fees ?? 0)],
            'daily' => $daily,
            'top_listings' => $topListings,
            'top_cities' => $topCities,
            'refunds' => DB::table('refund_requests')->where('created_at', '>=', $since)
                ->selectRaw('count(*) as requests, coalesce(sum(refund_usd),0) as usd')->first(),
            'users' => DB::table('profiles')
                ->selectRaw('count(*) as total, count(*) filter (where created_at >= ?) as new', [$since])->first(),
            'partners' => DB::table('partners')
                ->selectRaw("count(*) as total, count(*) filter (where status = 'approved') as approved")->first(),
            'listings' => DB::table('listings')
                ->selectRaw('count(*) as total, count(*) filter (where active) as active')->first(),
        ];
    }

    // admin_growth(p_days): signups, requests and what they turned into.
    public function growth(User $user, ?int $days = 30): array
    {
        $this->onlyAdmin($user);
        $d = max(1, min((int) ($days ?: 30), 365));
        $since = now()->subDays($d);
        $b = DB::table('bookings')->where('created_at', '>', $since);

        return [
            'days' => $d,
            'signups' => DB::table('profiles')->where('created_at', '>', $since)->where('role', 'tourist')->count(),
            'new_partners' => DB::table('partners')->where('created_at', '>', $since)->count(),
            'requests' => (clone $b)->count(),
            'accepted' => (clone $b)->whereIn('status', ['confirmed', 'done'])->count(),
            'declined' => (clone $b)->where('status', 'declined')->count(),
            'expired' => (clone $b)->where('status', 'expired')->count(),
            'done' => (clone $b)->where('status', 'done')->count(),
            'paid_orders' => DB::table('orders')->where('created_at', '>', $since)->where('status', 'paid')->count(),
            'gross_usd' => (float) DB::table('orders')->where('created_at', '>', $since)->where('status', 'paid')->sum('total_usd'),
            'views' => (int) DB::table('listing_views_daily')->where('day', '>', now()->subDays($d)->toDateString())->sum('n'),
            'avg_reply_hours' => (float) DB::table('partner_reply_stats')->avg('avg_hours'),
            'top_cities' => DB::table('bookings as bk')->join('listings as l', 'l.id', '=', 'bk.listing_id')
                ->where('bk.created_at', '>', $since)->groupBy('l.city')->orderByRaw('count(*) desc')->limit(5)
                ->get(['l.city', DB::raw('count(*) as n')])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    // admin_report(p_from, p_to): bookings per month and listing type.
    public function report(User $user, string $from, string $to): array
    {
        $this->onlyAdmin($user);

        return DB::table('bookings as b')->join('listings as l', 'l.id', '=', 'b.listing_id')
            ->whereIn('b.status', ['requested', 'confirmed', 'done'])
            ->whereRaw('b.created_at::date between ? and ?', [$from, $to])
            ->groupByRaw("date_trunc('month', b.created_at), l.kind")
            ->orderByRaw("date_trunc('month', b.created_at) desc, l.kind")
            ->get([
                DB::raw("to_char(date_trunc('month', b.created_at), 'YYYY-MM') as month"),
                'l.kind',
                DB::raw('count(*) as bookings'),
                DB::raw('coalesce(sum(b.total_usd),0) as gross_usd'),
                DB::raw('coalesce(sum(b.platform_fee_usd),0) as fees_usd'),
            ])->map(fn ($r) => (array) $r)->all();
    }

    // admin_issue_signup_code(p_user): make a fresh confirmation code for an account that
    // has not confirmed its email yet, and hand the six digits to the admin.
    //
    // Why an admin can do this: the site emails the code, and while no mail account is
    // connected the email never arrives. The admin can then read the code to the person
    // (on the phone, or across the desk) so the signup can finish. Only the hash is kept
    // in the database; the plain code exists only in this reply and expires in 15 minutes.
    public function issueSignupCode(User $user, string $userId): array
    {
        $this->onlyAdmin($user);

        $u = DB::table('users as u')->leftJoin('profiles as p', 'p.id', '=', 'u.id')
            ->where('u.id', $userId)
            ->first(['u.id', 'u.email', 'u.email_verified_at', 'p.full_name']);
        abort_if(! $u, 404, 'No such account');
        abort_if($u->email_verified_at !== null, 422, 'That account has already confirmed its email');

        $res = SignupCode::issue($u->id, $u->email);

        return [
            'code' => $res['code'],
            'minutes' => $res['minutes'],
            'sent' => $res['sent'],          // false while the mail account is not connected
            'email' => $u->email,
            'full_name' => $u->full_name,
        ];
    }

    // admin_pending_users(): the accounts that signed up but have not confirmed their email
    // yet, newest first. The admin console lists them so a code can be issued in one click.
    public function pendingUsers(User $user): array
    {
        $this->onlyAdmin($user);

        return DB::table('users as u')->leftJoin('profiles as p', 'p.id', '=', 'u.id')
            ->whereNull('u.email_verified_at')
            // The import created stand-in accounts ("removed-...@example.invalid") for rows
            // whose owner was deleted years ago. Nobody can sign in to them, so they are not
            // listed here: they would only fill the page with rows nothing can be done about.
            ->where('u.email', 'not like', 'removed-%@example.invalid')
            ->orderByDesc('u.created_at')
            ->limit(50)
            ->get(['u.id', 'u.email', 'u.created_at', 'p.full_name', 'p.phone', 'p.role'])
            ->map(fn ($r) => (array) $r)->all();
    }

    // admin_find_users(q): find an account by email or name.
    public function findUsers(User $user, ?string $q): array
    {
        $this->onlyAdmin($user);
        $q = trim((string) $q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        return DB::table('users as u')->leftJoin('profiles as p', 'p.id', '=', 'u.id')
            ->where(fn ($w) => $w->where('u.email', 'ilike', "%$q%")->orWhere('p.full_name', 'ilike', "%$q%"))
            ->orderByRaw('p.full_name nulls last')->limit(15)
            ->get(['u.id', 'p.full_name', 'u.email', 'p.role'])->map(fn ($r) => (array) $r)->all();
    }

    // admin_set_order(p_order, p_status, p_ref): correct an order by hand.
    public function setOrder(User $user, string $orderId, string $status, ?string $ref = null): bool
    {
        $this->onlyAdmin($user);
        abort_unless(in_array($status, ['awaiting_payment', 'paid', 'cancelled', 'refunded'], true), 422, 'Bad status');

        DB::table('orders')->where('id', $orderId)->update([
            'status' => $status,
            'payment_ref' => $ref ?: DB::raw('payment_ref'),
        ]);
        if (in_array($status, ['cancelled', 'refunded'], true)) {
            DB::table('bookings')->where('order_id', $orderId)->whereIn('status', ['requested', 'confirmed'])
                ->update(['status' => 'cancelled']);
        }
        $order = DB::table('orders')->where('id', $orderId)->first();
        Notify::to($order->tourist_id ?? null, 'Order '.($order->invoice_no ?? '').' '.$status, '', 'account.html');

        return true;
    }

    // admin_process_refund(p_req, p_approve, p_note)
    public function processRefund(User $user, string $requestId, bool $approve, ?string $note = null): bool
    {
        $this->onlyAdmin($user);
        $r = DB::table('refund_requests')->where('id', $requestId)->first();
        abort_if(! $r || $r->status !== 'pending', 404, 'Request not pending');

        DB::table('refund_requests')->where('id', $requestId)->update([
            'status' => $approve ? 'processed' : 'rejected',
            'note' => $note ?: $r->note,
            'processed_at' => now(),
        ]);
        if ($approve && ! DB::table('bookings')->where('order_id', $r->order_id)
            ->whereIn('status', ['requested', 'confirmed', 'done'])->exists()) {
            DB::table('orders')->where('id', $r->order_id)->update(['status' => 'refunded']);
        }
        Notify::to($r->tourist_id, $approve ? 'Refund processed' : 'Refund not approved', (string) $note, 'account.html');

        return true;
    }

    // admin_process_withdrawal(p_id, p_action, p_note)
    public function processWithdrawal(User $user, string $id, string $action, ?string $note = null): string
    {
        $this->onlyAdmin($user);
        $w = DB::table('withdrawals')->where('id', $id)->first();
        abort_if(! $w, 404, 'Not found');

        if ($action === 'approve' && $w->status === 'requested') {
            [$new, $title] = ['approved', 'Withdrawal approved'];
        } elseif ($action === 'paid' && in_array($w->status, ['requested', 'approved'], true)) {
            [$new, $title] = ['paid', 'Withdrawal paid'];
        } elseif ($action === 'reject' && in_array($w->status, ['requested', 'approved'], true)) {
            abort_if(trim((string) $note) === '', 422, 'Add a reason');
            [$new, $title] = ['rejected', 'Withdrawal not approved'];
        } else {
            abort(422, 'This request cannot be changed that way');
        }

        DB::table('withdrawals')->where('id', $id)->update(['status' => $new, 'note' => $note ?: $w->note, 'processed_at' => now()]);
        Notify::to($w->user_id, $title, $note ?: '$'.$w->amount_usd, 'partner-dashboard.html');
        $this->audit($user, 'withdrawals', $id, $new);

        return $new;
    }

    public function withdrawals(User $user): array
    {
        $this->onlyAdmin($user);

        return DB::table('withdrawals as w')->join('partners as p', 'p.id', '=', 'w.partner_id')
            ->orderByDesc('w.created_at')->limit(200)
            ->get(['w.id', 'w.created_at', 'p.business_name', 'w.amount_usd', 'w.method',
                'w.account_name', 'w.account_number', 'w.bank_name', 'w.status', 'w.note'])
            ->map(fn ($r) => (array) $r)->all();
    }

    public function reviews(User $user): array
    {
        $this->onlyAdmin($user);

        return DB::table('reviews as r')->join('listings as l', 'l.id', '=', 'r.listing_id')
            ->join('partners as p', 'p.id', '=', 'l.partner_id')->leftJoin('profiles as pr', 'pr.id', '=', 'r.tourist_id')
            ->orderByDesc('r.created_at')->limit(200)
            ->get(['r.id', 'r.rating', 'r.body', 'r.created_at', 'r.hidden', 'r.hidden_reason',
                'l.title', 'p.business_name', DB::raw("coalesce(pr.full_name, 'Guest') as full_name")])
            ->map(fn ($r) => (array) $r)->all();
    }

    // admin_moderate_review(p_review, p_hide, p_reason)
    public function moderateReview(User $user, string $reviewId, bool $hide, ?string $reason = null): bool
    {
        $this->onlyAdmin($user);
        DB::table('reviews')->where('id', $reviewId)->update([
            'hidden' => $hide ? 1 : 0,
            'hidden_reason' => $hide ? $reason : null,
        ]);
        $this->audit($user, 'reviews', $reviewId, $hide ? 'hidden' : 'restored');

        return true;
    }

    // The three settings the admin can change from the console.
    public function setMinWithdrawal(User $user, $min): bool
    {
        $this->onlyAdmin($user);
        abort_if($min === null || $min < 1, 422, 'Minimum must be at least 1');
        $this->setSetting('payouts', ['min_withdrawal' => (float) $min]);

        return true;
    }

    public function setPayHours(User $user, $hours): bool
    {
        $this->onlyAdmin($user);
        abort_if($hours < 1 || $hours > 168, 422, 'Choose between 1 and 168 hours');
        $this->setSetting('booking', array_merge(\App\Support\Settings::get('booking', []), ['pay_hours' => (int) $hours]));

        return true;
    }

    public function setResponseHours(User $user, $hours): bool
    {
        $this->onlyAdmin($user);
        abort_if($hours < 1 || $hours > 168, 422, 'Choose between 1 and 168 hours');
        $this->setSetting('booking', array_merge(\App\Support\Settings::get('booking', []), ['response_hours' => (int) $hours]));

        return true;
    }

    private function setSetting(string $key, array $value): void
    {
        DB::table('platform_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value), 'updated_at' => now()]
        );
    }

    // admin_decide_dispute(p_ticket, p_pct, p_note): settle a dispute with a refund share.
    public function decideDispute(User $user, string $ticketId, int $pct, ?string $note = null): bool
    {
        $this->onlyAdmin($user);
        $t = DB::table('support_tickets')->where('id', $ticketId)->first();
        abort_if(! $t || $t->category !== 'dispute' || ! $t->booking_id, 422, 'Not a dispute ticket');
        abort_if($t->decided_at !== null, 422, 'Already decided');
        abort_if($pct < 0 || $pct > 100, 422, 'Percent must be 0 to 100');

        $b = DB::table('bookings')->where('id', $t->booking_id)->first();
        $amount = round(((float) ($b->total_usd ?? 0)) * $pct / 100, 2);

        if ($pct > 0 && $b && $b->order_id && $b->tourist_id === $t->user_id) {
            abort_if(DB::table('refund_requests')->where('order_id', $b->order_id)->where('status', '!=', 'rejected')->exists(),
                422, 'A refund already exists for this order');
            DB::table('refund_requests')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'order_id' => $b->order_id, 'tourist_id' => $b->tourist_id,
                'refund_pct' => $pct, 'refund_usd' => $amount, 'status' => 'processed',
                'note' => 'Dispute decision', 'created_at' => now(), 'processed_at' => now(),
            ]);
        }

        DB::table('support_tickets')->where('id', $ticketId)->update([
            'dispute_decision_pct' => $pct,
            'dispute_note' => $note ? mb_substr($note, 0, 500) : null,
            'decided_at' => now(), 'status' => 'resolved', 'closed_at' => now(), 'last_message_at' => now(),
        ]);
        $message = $pct === 0
            ? 'Our decision on your dispute: no refund.'
            : "Our decision on your dispute: a $pct% refund (\$$amount).";
        if (trim((string) $note) !== '') {
            $message .= ' '.trim((string) $note);
        }
        Notify::to($t->user_id, 'Dispute decision', $message, 'app.html#support');

        return true;
    }

    // Every admin decision leaves a line in the audit table, so nothing is silent.
    private function audit(User $user, string $table, string $rowId, string $change): void
    {
        DB::table('admin_audit')->insert([
            'actor' => $user->id, 'tbl' => $table, 'row_id' => $rowId,
            'change' => $change, 'at' => now(),
        ]);
    }
}
