<?php

namespace App\Services;

use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// The support inbox. A ticket belongs to one user and holds messages; admins see every
// ticket, users see their own, and internal notes stay inside the admin view.
class SupportService
{
    // support_unread(): how many messages are waiting for this person.
    public function unread(User $user): int
    {
        if (Access::isAdmin($user)) {
            return (int) DB::table('support_messages')
                ->where('from_support', 0)->where('system', 0)->whereNull('read_at')->count();
        }

        return (int) DB::table('support_messages as m')
            ->join('support_tickets as t', 't.id', '=', 'm.ticket_id')
            ->where('t.user_id', $user->id)->where('m.from_support', 1)
            ->where('m.internal', 0)->whereNull('m.read_at')->count();
    }

    // support_list(p_status): tickets with the last message, the unread count and the rating.
    public function list(User $user, ?string $status = null): array
    {
        $admin = Access::isAdmin($user);

        $q = DB::table('support_tickets as t')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('profiles as p', 'p.id', '=', 't.user_id')
            ->leftJoin('bookings as bk', 'bk.id', '=', 't.booking_id')
            ->leftJoin('listings as l', 'l.id', '=', 'bk.listing_id')
            ->where(function ($w) use ($admin, $user) {
                $admin ? $w->whereRaw('1 = 1') : $w->where('t.user_id', $user->id);
            });

        if ($status === 'active') {
            $q->whereIn('t.status', ['open', 'in_progress', 'waiting_user']);
        } elseif ($status) {
            $q->where('t.status', $status);
        }

        $tickets = $q->orderByDesc('t.last_message_at')->limit(200)
            ->get(['t.id', 't.user_id', 'p.full_name', 'u.email', 'p.role', 't.subject', 't.category',
                't.status', 't.booking_id', 'l.title as listing_title', 't.last_message_at', 't.csat'])
            ->map(function ($t) use ($admin) {
                $last = DB::table('support_messages')->where('ticket_id', $t->id)
                    ->when(! $admin, fn ($w) => $w->where('internal', 0))
                    ->orderByDesc('created_at')->first(['body']);
                $unread = DB::table('support_messages')->where('ticket_id', $t->id)
                    ->whereNull('read_at')->where('internal', 0)->where('system', 0)
                    ->where('from_support', $admin ? 0 : 1)->count();

                return array_merge((array) $t, [
                    'last_body' => $last->body ?? '[attachment]',
                    'unread' => (int) $unread,
                ]);
            })->all();

        // Tickets with unread messages first, then the newest.
        usort($tickets, fn ($a, $b) => [$b['unread'] > 0, $b['last_message_at']] <=> [$a['unread'] > 0, $a['last_message_at']]);

        return $tickets;
    }

    // support_open_ticket(p_subject, p_category, p_booking, p_body, p_user)
    public function openTicket(User $user, ?string $subject, ?string $category, ?string $bookingId, ?string $body, ?string $forUser = null): string
    {
        $admin = Access::isAdmin($user);
        $subject = trim((string) $subject);
        $body = trim((string) $body);
        abort_if(mb_strlen($subject) < 2 || mb_strlen($subject) > 120, 422, 'Add a short subject');
        abort_if(mb_strlen($body) < 1 || mb_strlen($body) > 2000, 422, 'Write a message (up to 2000 characters)');

        $owner = ($admin && $forUser) ? $forUser : $user->id;
        abort_unless(DB::table('users')->where('id', $owner)->exists(), 422, 'Unknown user');
        if (! in_array($category, ['general', 'booking', 'payment', 'complaint', 'report', 'dispute', 'other'], true)) {
            $category = 'general';
        }
        abort_if(DB::table('support_tickets')->where('user_id', $owner)->where('created_at', '>', now()->subHour())->count() >= 10, 429,
            'Too many tickets, please continue in an existing one');

        $pct = null;
        if ($bookingId) {
            $mine = DB::table('bookings as bk')->join('listings as l', 'l.id', '=', 'bk.listing_id')
                ->leftJoin('partners as p', 'p.id', '=', 'l.partner_id')
                ->where('bk.id', $bookingId)
                ->where(fn ($q) => $q->where('bk.tourist_id', $owner)->orWhere('p.user_id', $owner))
                ->first(['bk.starts_at']);
            abort_if(! $mine, 422, 'That booking is not yours');
            if ($category === 'dispute') {
                $hours = (strtotime($mine->starts_at) - time()) / 3600;
                $pct = $hours >= 48 ? 100 : ($hours >= 24 ? 50 : 0);
            }
        }
        abort_if($category === 'dispute' && ! $bookingId, 422, 'Choose the booking you are disputing');

        $id = (string) Str::uuid();
        DB::table('support_tickets')->insert([
            'id' => $id, 'user_id' => $owner, 'booking_id' => $bookingId, 'subject' => $subject,
            'category' => $category, 'status' => $admin ? 'waiting_user' : 'open',
            'dispute_pct_suggested' => $pct, 'created_at' => now(), 'last_message_at' => now(),
        ]);
        DB::table('support_messages')->insert([
            'id' => (string) Str::uuid(), 'ticket_id' => $id, 'sender_id' => $user->id,
            'from_support' => $admin, 'internal' => 0, 'body' => $body, 'created_at' => now(),
        ]);

        return $id;
    }

    // support_send(p_ticket, p_body, p_path, p_name, p_type, p_internal)
    public function send(User $user, string $ticketId, ?string $body, ?string $path = null,
                         ?string $name = null, ?string $type = null, $internal = false): string
    {
        $admin = Access::isAdmin($user);
        $ticket = DB::table('support_tickets')->where('id', $ticketId)->first();
        abort_if(! $ticket || ($ticket->user_id !== $user->id && ! $admin), 404, 'Ticket not found');

        $body = trim((string) $body);
        abort_if(mb_strlen($body) > 2000 || ($body === '' && ! $path), 422, 'Write a message (up to 2000 characters)');
        abort_if($path && ! str_starts_with($path, $ticket->user_id.'/'), 422, 'Bad attachment');
        abort_if(DB::table('support_messages')->where('sender_id', $user->id)->where('created_at', '>', now()->subMinute())->count() >= 20,
            429, 'Too many messages, slow down');

        $id = (string) Str::uuid();
        DB::table('support_messages')->insert([
            'id' => $id, 'ticket_id' => $ticketId, 'sender_id' => $user->id, 'from_support' => $admin,
            'internal' => ($admin && $internal) ? 1 : 0, 'body' => $body, 'attach_path' => $path,
            'attach_name' => $name ? mb_substr($name, 0, 120) : null,
            'attach_type' => $type ? mb_substr($type, 0, 60) : null, 'created_at' => now(),
        ]);

        if (! ($admin && $internal)) {
            DB::table('support_tickets')->where('id', $ticketId)->update([
                'last_message_at' => now(), 'closed_at' => null,
                'status' => $admin ? (in_array($ticket->status, ['open', 'in_progress'], true) ? 'waiting_user' : $ticket->status) : 'open',
            ]);
        }

        return $id;
    }

    // support_mark_read(p_ticket)
    public function markRead(User $user, string $ticketId): bool
    {
        if (Access::isAdmin($user)) {
            DB::table('support_messages')->where('ticket_id', $ticketId)
                ->where('from_support', 0)->where('system', 0)->whereNull('read_at')->update(['read_at' => now()]);

            return true;
        }

        $own = DB::table('support_tickets')->where('id', $ticketId)->where('user_id', $user->id)->exists();
        if (! $own) {
            return false;
        }
        DB::table('support_messages')->where('ticket_id', $ticketId)
            ->where('from_support', 1)->where('internal', 0)->whereNull('read_at')->update(['read_at' => now()]);

        return true;
    }

    // support_rate(p_ticket, p_score, p_note)
    public function rate(User $user, string $ticketId, $score, ?string $note = null): bool
    {
        $score = (int) $score;
        abort_if($score < 1 || $score > 5, 422, 'Choose 1 to 5');
        $ok = DB::table('support_tickets')->where('id', $ticketId)->where('user_id', $user->id)
            ->whereIn('status', ['resolved', 'closed'])->whereNull('csat')
            ->update(['csat' => $score, 'csat_note' => mb_substr(trim((string) $note), 0, 500)]);
        abort_if(! $ok, 422, 'You can rate a resolved ticket once');

        return true;
    }

    // support_my_bookings(): the bookings a ticket can be attached to.
    public function myBookings(User $user): array
    {
        $partnerId = Access::partnerId($user);

        return DB::table('bookings as bk')->join('listings as l', 'l.id', '=', 'bk.listing_id')
            ->where(function ($q) use ($user, $partnerId) {
                $q->where('bk.tourist_id', $user->id);
                if ($partnerId) {
                    $q->orWhere('l.partner_id', $partnerId);
                }
            })
            ->orderByDesc('bk.starts_at')->limit(50)
            ->get(['bk.id', 'l.title', 'bk.starts_at', 'bk.status'])->map(fn ($r) => (array) $r)->all();
    }

    // support_set_status(p_ticket, p_status): admin only.
    public function setStatus(User $user, string $ticketId, string $status): bool
    {
        abort_unless(Access::isAdmin($user), 403, 'Admins only');
        abort_unless(in_array($status, ['open', 'in_progress', 'waiting_user', 'resolved', 'closed'], true), 422, 'Bad status');
        DB::table('support_tickets')->where('id', $ticketId)->update([
            'status' => $status,
            'closed_at' => in_array($status, ['resolved', 'closed'], true) ? now() : null,
        ]);

        return true;
    }
}
