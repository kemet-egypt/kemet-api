<?php

namespace App\Console\Commands;

use App\Support\Notify;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// The housekeeping the old database ran on a timer. One command with a named task so the
// scheduler reads like a list of jobs:
//
//   php artisan kemet:job expire-requests     booking requests nobody answered in time
//   php artisan kemet:job expire-unpaid       accepted bookings that were never paid
//   php artisan kemet:job remind             the 24 hour reminder and the partner nudge
//   php artisan kemet:job remind-unpaid      "pay before your dates are released"
//   php artisan kemet:job close-support      support tickets nobody answered
//
// The schedule in routes/console.php runs each of them on its own interval.
class KemetJobs extends Command
{
    protected $signature = 'kemet:job {task}';

    protected $description = 'Run one housekeeping task (expire-requests, expire-unpaid, remind, remind-unpaid, close-support)';

    public function handle(): int
    {
        $n = match ($this->argument('task')) {
            'expire-requests' => $this->expireRequests(),
            'expire-unpaid' => $this->expireUnpaid(),
            'remind' => $this->remind(),
            'remind-unpaid' => $this->remindUnpaid(),
            'close-support' => $this->closeSupport(),
            default => null,
        };

        if ($n === null) {
            $this->error('Unknown task');

            return self::FAILURE;
        }
        $this->line($this->argument('task').": $n row(s)");
        logger('kemet job '.$this->argument('task').' -> '.$n.' row(s)');

        return self::SUCCESS;
    }

    // A request the partner never answered (or whose date already passed) expires, and any
    // order waiting on it is released.
    private function expireRequests(): int
    {
        $rows = DB::table('bookings')->where('status', 'requested')
            ->where(fn ($q) => $q->where('respond_by', '<', now())->orWhere('starts_at', '<', now()))
            ->get();
        foreach ($rows as $b) {
            DB::table('bookings')->where('id', $b->id)->update(['status' => 'expired', 'responded_at' => now()]);
            $this->releaseOrder($b, 'Partner did not respond in time');
        }

        return $rows->count();
    }

    // Accepted but never paid: the dates go back to the partner.
    private function expireUnpaid(): int
    {
        $rows = DB::table('bookings as bk')->join('orders as o', 'o.id', '=', 'bk.order_id')
            ->where('bk.status', 'confirmed')->whereNotNull('bk.pay_by')->where('bk.pay_by', '<', now())
            ->where('o.status', '!=', 'paid')->get(['bk.*']);
        foreach ($rows as $b) {
            DB::table('bookings')->where('id', $b->id)->update([
                'status' => 'expired', 'expire_reason' => 'unpaid',
                'responded_at' => $b->responded_at ?: now(),
            ]);
            $this->releaseOrder($b, 'Not paid in time');
        }

        return $rows->count();
    }

    // One reminder to the tourist 24 hours before the trip, one nudge to a partner who has
    // left a request sitting for 12 hours.
    private function remind(): int
    {
        $n = 0;
        $soon = DB::table('bookings as bk')->join('listings as l', 'l.id', '=', 'bk.listing_id')
            ->leftJoin('partners as p', 'p.id', '=', 'l.partner_id')
            ->where('bk.status', 'confirmed')->where('bk.rem24', 0)
            ->where('bk.starts_at', '>', now())->where('bk.starts_at', '<=', now()->addDay())
            ->get(['bk.id', 'bk.tourist_id', 'bk.starts_at', 'l.title', 'p.user_id as partner_user']);
        foreach ($soon as $b) {
            $when = date('Y-m-d', strtotime($b->starts_at));
            Notify::to($b->tourist_id, 'Reminder: your booking is within 24 hours', $b->title.'. '.$when, 'app.html#bookings');
            Notify::to($b->partner_user, 'Reminder: a booking starts within 24 hours', $b->title.'. '.$when, 'partner-dashboard.html');
            DB::table('bookings')->where('id', $b->id)->update(['rem24' => 1]);
            $n++;
        }

        $stale = DB::table('bookings as bk')->join('listings as l', 'l.id', '=', 'bk.listing_id')
            ->join('partners as p', 'p.id', '=', 'l.partner_id')
            ->where('bk.status', 'requested')->where('bk.partner_nudged', 0)
            ->where('bk.created_at', '<', now()->subHours(12))
            ->where(fn ($q) => $q->whereNull('bk.respond_by')->orWhere('bk.respond_by', '>', now()))
            ->get(['bk.id', 'l.title', 'p.user_id as partner_user']);
        foreach ($stale as $b) {
            Notify::to($b->partner_user, 'A booking request is waiting for your answer', $b->title, 'partner-dashboard.html');
            DB::table('bookings')->where('id', $b->id)->update(['partner_nudged' => 1]);
            $n++;
        }

        return $n;
    }

    private function remindUnpaid(): int
    {
        $rows = DB::table('bookings as bk')->join('orders as o', 'o.id', '=', 'bk.order_id')
            ->join('listings as l', 'l.id', '=', 'bk.listing_id')
            ->where('bk.status', 'confirmed')->where('bk.pay_reminded', 0)
            ->whereNotNull('bk.pay_by')->where('bk.pay_by', '>', now())->where('bk.pay_by', '<', now()->addHours(6))
            ->where('o.status', '!=', 'paid')->get(['bk.id', 'bk.tourist_id', 'bk.pay_by', 'bk.order_id', 'l.title']);
        foreach ($rows as $b) {
            Notify::to($b->tourist_id, 'Reminder: pay to keep your booking',
                $b->title.'. Pay before '.date('Y-m-d H:i', strtotime($b->pay_by)).' (Cairo time) or the dates are released.',
                'invoice.html?id='.$b->order_id);
            DB::table('bookings')->where('id', $b->id)->update(['pay_reminded' => 1]);
        }

        return $rows->count();
    }

    // Support tickets close themselves when the conversation has clearly ended.
    private function closeSupport(): int
    {
        $rows = DB::table('support_tickets')
            ->where(fn ($q) => $q->where(fn ($x) => $x->where('status', 'resolved')->where('closed_at', '<', now()->subDays(3)))
                ->orWhere(fn ($x) => $x->where('status', 'waiting_user')->where('last_message_at', '<', now()->subDays(7))))
            ->get(['id', 'status']);
        foreach ($rows as $t) {
            DB::table('support_tickets')->where('id', $t->id)->update(['status' => 'closed', 'closed_at' => now()]);
            DB::table('support_messages')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'ticket_id' => $t->id, 'sender_id' => null, 'from_support' => 1, 'system' => 1,
                'body' => $t->status === 'resolved'
                    ? 'This ticket was closed automatically after 3 days. Reply any time to reopen it.'
                    : 'This ticket was closed automatically because we did not hear back for 7 days. Reply any time to reopen it.',
                'read_at' => now(), 'created_at' => now(),
            ]);
        }

        return $rows->count();
    }

    // Same rule as the API: cancel the order, or queue a refund if it was already paid.
    private function releaseOrder($booking, string $why): void
    {
        if (! $booking->order_id) {
            return;
        }
        $order = DB::table('orders')->where('id', $booking->order_id)->first();
        if (! $order) {
            return;
        }
        if ($order->status === 'awaiting_payment') {
            $others = DB::table('bookings')->where('order_id', $order->id)->where('id', '!=', $booking->id)
                ->whereIn('status', ['requested', 'confirmed', 'done'])->exists();
            if (! $others) {
                DB::table('orders')->where('id', $order->id)->update(['status' => 'cancelled']);
            } else {
                DB::table('orders')->where('id', $order->id)->update([
                    'subtotal_usd' => max(0, $order->subtotal_usd - $booking->total_usd),
                    'fee_usd' => max(0, $order->fee_usd - $booking->platform_fee_usd),
                    'total_usd' => max(0, $order->total_usd - $booking->total_usd - $booking->platform_fee_usd),
                ]);
            }
        } elseif ($order->status === 'paid') {
            DB::table('refund_requests')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'order_id' => $order->id, 'tourist_id' => $order->tourist_id,
                'refund_pct' => 100, 'refund_usd' => round($booking->total_usd + $booking->platform_fee_usd, 2),
                'note' => $why, 'created_at' => now(),
            ]);
            Notify::to($order->tourist_id, 'Refund queued',
                '100% refund for '.$order->invoice_no.' because the booking was not accepted.', 'account.html');
        }
    }
}
