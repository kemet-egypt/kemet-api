<?php

namespace App\Services;

use App\Models\User;
use App\Support\Access;
use App\Support\Notify;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// The booking life cycle: a tourist checks a trip out (an order plus one request per item),
// each partner accepts or declines, the tourist pays once every request is answered, and the
// trip runs through its stages (on the way, arrived, started, finished).
class BookingService
{
    // checkout_trip(p_trip, p_currency): turns a draft trip into an order with bookings.
    public function checkout(User $user, string $tripId, string $currency = 'USD'): string
    {
        $trip = DB::table('trips')->where('id', $tripId)->where('user_id', $user->id)->first();
        abort_if(! $trip, 404, 'Trip not found');
        abort_if($trip->status !== 'draft', 422, 'This trip is already booked');

        $rates = Settings::get('fx')['rates'] ?? [];
        $rate = (float) ($rates[strtoupper($currency)] ?? 0);
        abort_if($rate <= 0, 422, 'Unsupported currency');
        $pct = Settings::feePercent();

        $items = DB::table('trip_items as ti')->join('listings as l', 'l.id', '=', 'ti.listing_id')
            ->where('ti.trip_id', $tripId)
            ->get(['ti.*', 'l.title', 'l.price_usd', 'l.price_unit', 'l.kind', 'l.active', 'l.attributes']);
        abort_if($items->isEmpty(), 422, 'Your trip is empty');

        $subtotal = 0.0;
        $lines = [];
        foreach ($items as $it) {
            abort_if(! $it->active, 422, "\"{$it->title}\" is no longer available");
            abort_if($it->price_usd === null, 422, "\"{$it->title}\" has no fixed price yet");
            abort_if($it->day < date('Y-m-d'), 422, "\"{$it->title}\" has a date in the past");

            $qty = $it->price_unit === 'per_night' ? max(1, (int) $it->nights) : 1;
            $line = app(ListingService::class)->effectivePrice($it->listing_id, $it->day, (float) $it->price_usd) * $qty;
            $subtotal += $line;

            $start = $it->day;
            $end = date('Y-m-d', strtotime($it->day.' +'.($it->price_unit === 'per_night' ? max(1, (int) $it->nights) : 0).' days'));
            $blocked = DB::table('availability_blocks')->where('listing_id', $it->listing_id)
                ->where('start_date', '<=', $end)->where('end_date', '>=', $start)->exists();
            abort_if($blocked, 422, "\"{$it->title}\" is not available on those dates");

            if (in_array($it->kind, ['room', 'property', 'car', 'guide_service'], true)) {
                $attrs = json_decode($it->attributes ?? '{}', true) ?: [];
                $inventory = max(1, (int) ($attrs['inventory'] ?? 1));
                $taken = DB::table('bookings')->where('listing_id', $it->listing_id)
                    ->whereIn('status', ['confirmed', 'requested'])
                    ->whereDate('starts_at', '<=', $end)
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $start))
                    ->count();
                abort_if($taken >= $inventory, 422, "\"{$it->title}\" is fully booked on those dates");
            }

            $lines[] = ['item' => $it, 'line' => round($line, 2), 'start' => $start, 'end' => $end, 'qty' => $qty];
        }

        $fee = round($subtotal * $pct / 100, 2);
        $orderId = (string) Str::uuid();

        DB::transaction(function () use ($user, $tripId, $orderId, $currency, $rate, $subtotal, $fee, $pct, $lines) {
            DB::table('orders')->insert([
                'id' => $orderId,
                'tourist_id' => $user->id,
                'trip_id' => $tripId,
                'currency' => strtoupper($currency),
                'fx_rate' => $rate,
                'subtotal_usd' => round($subtotal, 2),
                'fee_usd' => $fee,
                'total_usd' => round($subtotal + $fee, 2),
                'status' => 'awaiting_payment',
                'invoice_no' => $this->nextInvoiceNo(),
                'created_at' => now(),
            ]);

            $respondBy = now()->addHours(Settings::responseHours());
            foreach ($lines as $l) {
                DB::table('bookings')->insert([
                    'id' => (string) Str::uuid(),
                    'tourist_id' => $user->id,
                    'listing_id' => $l['item']->listing_id,
                    'starts_at' => $l['start'].' 00:00:00',
                    'ends_at' => $l['end'].' 00:00:00',
                    'total_usd' => $l['line'],
                    'platform_fee_usd' => round($l['line'] * $pct / 100, 2),
                    'status' => 'requested',
                    'order_id' => $orderId,
                    'guests' => (int) ($l['item']->guests ?? 1),
                    'respond_by' => $respondBy,
                    'created_at' => now(),
                ]);
            }
            DB::table('trips')->where('id', $tripId)->update(['status' => 'booked']);
        });

        return $orderId;
    }

    // cancel_order(p_order): the tourist drops an order that is still unpaid.
    public function cancelOrder(User $user, string $orderId): bool
    {
        $order = DB::table('orders')->where('id', $orderId)->where('tourist_id', $user->id)->first();
        abort_if(! $order, 404, 'Order not found');
        abort_if($order->status !== 'awaiting_payment', 422, 'Only an unpaid order can be cancelled here');

        DB::table('bookings')->where('order_id', $orderId)->whereIn('status', ['requested', 'confirmed'])
            ->update(['status' => 'cancelled']);
        DB::table('orders')->where('id', $orderId)->update(['status' => 'cancelled']);

        return true;
    }

    // order_pay_state(p_order): how many bookings are still pending, accepted or closed.
    public function payState(User $user, string $orderId): array
    {
        $order = DB::table('orders')->where('id', $orderId)
            ->where(fn ($q) => $q->where('tourist_id', $user->id)->orWhereRaw('1 = '.(Access::isAdmin($user) ? '1' : '0')))
            ->first();
        abort_if(! $order, 404, 'Order not found');

        $rows = DB::table('bookings')->where('order_id', $orderId)->get(['status', 'respond_by', 'pay_by']);
        $pending = $rows->where('status', 'requested')->count();
        $accepted = $rows->whereIn('status', ['confirmed', 'done'])->count();
        $closed = $rows->whereIn('status', ['declined', 'expired', 'cancelled'])->count();

        return [
            'pending' => $pending,
            'accepted' => $accepted,
            'closed' => $closed,
            'payable' => $pending === 0 && $accepted > 0,
            'respond_by' => $rows->where('status', 'requested')->min('respond_by'),
            'pay_by' => $rows->whereIn('status', ['confirmed'])->min('pay_by'),
        ];
    }

    // partner_respond(p_booking, p_action, p_reason): accept, decline or complete a booking.
    public function partnerRespond(User $user, string $bookingId, string $action, ?string $reason = null): string
    {
        $booking = $this->partnerBooking($user, $bookingId);
        $listing = DB::table('listings')->where('id', $booking->listing_id)->first();

        if ($action === 'confirm') {
            abort_if($booking->status !== 'requested', 422, 'Only a new request can be accepted');
            abort_if($booking->respond_by && strtotime($booking->respond_by) < time(), 422, 'The response time has passed. This request expired.');
            if (in_array($listing->kind, ['room', 'property', 'car'], true)) {
                $clash = DB::table('bookings')->where('listing_id', $booking->listing_id)
                    ->where('id', '!=', $booking->id)->where('status', 'confirmed')
                    ->whereDate('starts_at', '<=', substr($booking->ends_at ?? $booking->starts_at, 0, 10))
                    ->where(fn ($q) => $q->whereNull('ends_at')
                        ->orWhereDate('ends_at', '>=', substr($booking->starts_at, 0, 10)))
                    ->exists();
                abort_if($clash, 422, 'Another confirmed booking overlaps these dates');
            }
            $new = 'confirmed';
        } elseif ($action === 'decline') {
            abort_if(! in_array($booking->status, ['requested', 'confirmed'], true), 422, 'This booking is closed');
            abort_if(strlen(trim((string) $reason)) < 3, 422, 'Please give a short reason for declining');
            $new = 'declined';
        } elseif ($action === 'complete') {
            abort_if($booking->status !== 'confirmed', 422, 'Only a confirmed booking can be completed');
            abort_if(substr($booking->starts_at, 0, 10) > date('Y-m-d'), 422, 'The service date has not arrived yet');
            $new = 'done';
        } else {
            abort(422, 'Unknown action');
        }

        DB::table('bookings')->where('id', $bookingId)->update([
            'status' => $new,
            'responded_at' => in_array($new, ['confirmed', 'declined'], true) ? now() : $booking->responded_at,
            'decline_reason' => $new === 'declined' ? mb_substr(trim((string) $reason), 0, 300) : $booking->decline_reason,
        ]);

        if ($new === 'declined') {
            $this->releaseOrder($booking, 'Partner declined the booking');
        }
        Notify::to($booking->tourist_id, match ($new) {
            'confirmed' => 'Booking confirmed',
            'declined' => 'Booking declined',
            default => 'Trip completed',
        }, (string) ($listing->title ?? ''), 'app.html#bookings');

        return $new;
    }

    // set_pickup(p_booking, p_pickup, p_dropoff, p_time, p_phone): the tourist sets the details.
    public function setPickup(User $user, string $bookingId, ?string $pickup, ?string $dropoff, ?string $time, ?string $phone): bool
    {
        $ok = DB::table('bookings')->where('id', $bookingId)->where('tourist_id', $user->id)
            ->whereIn('status', ['requested', 'confirmed'])
            ->update([
                'pickup_place' => mb_substr((string) $pickup, 0, 200),
                'dropoff_place' => mb_substr((string) $dropoff, 0, 200),
                'pickup_time' => mb_substr((string) $time, 0, 40),
                'contact_phone' => mb_substr((string) $phone, 0, 40),
            ]);
        abort_if(! $ok, 422, 'Booking not found or can no longer be changed');

        return true;
    }

    // set_trip_stage(p_booking, p_stage): the partner moves the trip forward one stage.
    public function setStage(User $user, string $bookingId, string $stage): bool
    {
        $order = ['on_way', 'arrived', 'started', 'finished'];
        $booking = $this->partnerBooking($user, $bookingId);
        abort_if($booking->status !== 'confirmed', 422, 'Only a confirmed booking has trip stages');
        abort_if(! in_array($stage, $order, true), 422, 'Unknown stage');
        if ($booking->trip_stage) {
            abort_if(array_search($stage, $order, true) <= array_search($booking->trip_stage, $order, true), 422, 'That stage was already reached');
        }

        DB::table('bookings')->where('id', $bookingId)->update(['trip_stage' => $stage, 'trip_stage_at' => now()]);
        $this->stageNote($booking, $stage);

        return true;
    }

    // my_pickup_code(p_booking): the four digit code the tourist shows the partner.
    public function pickupCode(User $user, string $bookingId): ?string
    {
        $ok = DB::table('bookings')->where('id', $bookingId)->where('tourist_id', $user->id)
            ->where('status', 'confirmed')->exists();

        return $ok ? $this->codeFor($bookingId) : null;
    }

    // verify_pickup_code(p_booking, p_code): the partner types the code to start the trip.
    public function verifyCode(User $user, string $bookingId, ?string $code): bool
    {
        $booking = $this->partnerBooking($user, $bookingId);
        abort_if($booking->status !== 'confirmed', 422, 'Only a confirmed booking can be started');

        $expected = $this->codeFor($bookingId);
        $attempts = (int) DB::table('booking_codes')->where('booking_id', $bookingId)->value('attempts');
        abort_if($attempts >= 5, 429, 'Too many wrong codes. Contact support.');

        if (trim((string) $code) !== $expected) {
            DB::table('booking_codes')->where('booking_id', $bookingId)->increment('attempts');

            return false;
        }

        DB::table('bookings')->where('id', $bookingId)->update([
            'trip_stage' => $booking->trip_stage === 'finished' ? $booking->trip_stage : 'started',
            'trip_stage_at' => now(),
            'code_verified' => 1,
        ]);
        $this->stageNote($booking, 'started');

        return true;
    }

    // request_reschedule(p_booking, p_start): the tourist asks for a new date.
    public function requestReschedule(User $user, string $bookingId, ?string $start): string
    {
        $booking = DB::table('bookings')->where('id', $bookingId)->where('tourist_id', $user->id)->first();
        abort_if(! $booking, 404, 'Booking not found');
        abort_if($booking->status !== 'confirmed', 422, 'Only a confirmed booking can be rescheduled');
        abort_if(! $booking->starts_at || strtotime($booking->starts_at) - time() < 86400, 422, 'Rescheduling closes 24 hours before the start');
        abort_if(! $start || strtotime($start) < strtotime('tomorrow'), 422, 'Pick a future date');
        abort_if(DB::table('reschedule_requests')->where('booking_id', $bookingId)->where('status', 'pending')->exists(), 422, 'You already have a pending request');

        // Keep the original time of day, move it to the new date.
        $newStart = $start.' '.date('H:i:s', strtotime($booking->starts_at));
        $newEnd = $booking->ends_at
            ? date('Y-m-d H:i:s', strtotime($newStart) + (strtotime($booking->ends_at) - strtotime($booking->starts_at)))
            : null;

        $id = (string) Str::uuid();
        DB::table('reschedule_requests')->insert([
            'id' => $id, 'booking_id' => $bookingId, 'new_starts_at' => $newStart,
            'new_ends_at' => $newEnd, 'status' => 'pending', 'created_at' => now(),
        ]);

        $info = DB::table('bookings as b')->join('listings as l', 'l.id', '=', 'b.listing_id')
            ->join('partners as p', 'p.id', '=', 'l.partner_id')
            ->where('b.id', $bookingId)->first(['p.user_id', 'l.title']);
        Notify::to($info->user_id ?? null, 'Reschedule request',
            ($info->title ?? '').'. New date '.substr($newStart, 0, 10), 'partner-dashboard.html');

        return $id;
    }

    // respond_reschedule(p_request, p_accept, p_reason): the partner answers the new date.
    public function respondReschedule(User $user, string $requestId, bool $accept, ?string $reason = null): string
    {
        $req = DB::table('reschedule_requests')->where('id', $requestId)->first();
        abort_if(! $req || $req->status !== 'pending', 404, 'Request not found');
        $booking = $this->partnerBooking($user, $req->booking_id);
        $title = DB::table('listings')->where('id', $booking->listing_id)->value('title');

        if ($accept) {
            $blocked = DB::table('availability_blocks')->where('listing_id', $booking->listing_id)
                ->where('start_date', '<=', substr($req->new_ends_at ?? $req->new_starts_at, 0, 10))
                ->where('end_date', '>=', substr($req->new_starts_at, 0, 10))->exists();
            abort_if($blocked, 422, 'Those dates are blocked in your calendar');

            DB::table('bookings')->where('id', $booking->id)
                ->update(['starts_at' => $req->new_starts_at, 'ends_at' => $req->new_ends_at, 'trip_stage' => null, 'rem24' => 0]);
            DB::table('reschedule_requests')->where('id', $requestId)->update(['status' => 'accepted', 'decided_at' => now()]);
            Notify::to($booking->tourist_id, 'New date confirmed', ($title ?? '').'. Now '.substr($req->new_starts_at, 0, 10), 'app.html#bookings');

            return 'accepted';
        }

        abort_if(strlen(trim((string) $reason)) < 3, 422, 'Please give a short reason');
        DB::table('reschedule_requests')->where('id', $requestId)
            ->update(['status' => 'declined', 'reason' => mb_substr(trim((string) $reason), 0, 300), 'decided_at' => now()]);
        Notify::to($booking->tourist_id, 'Reschedule declined',
            ($title ?? '').'. Your original date stays. '.mb_substr(trim((string) $reason), 0, 120), 'app.html#bookings');

        return 'declined';
    }

    // ---- small helpers used above -------------------------------------------------

    // The booking, but only if this user is the partner who owns the listing.
    private function partnerBooking(User $user, string $bookingId)
    {
        $partnerId = Access::partnerId($user);
        $booking = $partnerId ? DB::table('bookings as bk')
            ->join('listings as l', 'l.id', '=', 'bk.listing_id')
            ->where('bk.id', $bookingId)->where('l.partner_id', $partnerId)
            ->first(['bk.*']) : null;
        abort_if(! $booking, 404, 'Booking not found');

        return $booking;
    }

    // The four digit pickup code, created the first time someone asks for it.
    private function codeFor(string $bookingId): string
    {
        $code = DB::table('booking_codes')->where('booking_id', $bookingId)->value('code');
        if (! $code) {
            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            DB::table('booking_codes')->insert(['booking_id' => $bookingId, 'code' => $code, 'attempts' => 0]);
        }

        return $code;
    }

    private function stageNote($booking, string $stage): void
    {
        $title = DB::table('listings')->where('id', $booking->listing_id)->value('title');
        $text = match ($stage) {
            'on_way' => 'Your driver is on the way',
            'arrived' => 'Your driver has arrived',
            'started' => 'Your trip has started',
            default => 'Your trip is finished',
        };
        Notify::to($booking->tourist_id, $text, (string) $title, 'app.html#bookings');
    }

    // When a booking falls through: cancel the order, or queue a full refund if it was paid.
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
                'id' => (string) Str::uuid(),
                'order_id' => $order->id,
                'tourist_id' => $order->tourist_id,
                'refund_pct' => 100,
                'refund_usd' => round($booking->total_usd + $booking->platform_fee_usd, 2),
                'note' => $why,
                'created_at' => now(),
            ]);
            Notify::to($order->tourist_id, 'Refund queued',
                '100% refund for '.$order->invoice_no.' because the booking was not accepted. We will process it and confirm.',
                'account.html');
        }
    }

    // KMT-<number>, the invoice number shown on the receipt.
    // The number comes from a Postgres sequence, taken inside the order's transaction: nextval() is
    // atomic, so two bookings placed at the same moment get two numbers, and a number is never handed
    // out again even if its order is deleted. The unique index on orders.invoice_no is the backstop.
    private function nextInvoiceNo(): string
    {
        $n = (int) DB::selectOne("SELECT nextval('order_invoice_seq') AS n")->n;

        return 'KMT-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }
}
