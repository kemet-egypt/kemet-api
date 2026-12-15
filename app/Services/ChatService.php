<?php

namespace App\Services;

use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;

// Chat between a tourist and a partner about one booking, plus the "seen" heartbeat.
class ChatService
{
    // chat_unread(): [{booking_id, count}] for every booking chat with new messages.
    public function unread(User $user): array
    {
        return DB::table('messages as m')
            ->where('m.sender_id', '!=', $user->id)
            ->whereNull('m.read_at')
            ->whereIn('m.booking_id', Access::chatBookingIds($user))
            ->groupBy('m.booking_id')
            ->get(['m.booking_id', DB::raw('count(*) as count')])
            ->map(fn ($r) => ['booking_id' => $r->booking_id, 'count' => (int) $r->count])->all();
    }

    // mark_chat_read(b): everything the other side sent in this booking is now read.
    public function markRead(User $user, ?string $bookingId): bool
    {
        if (! Access::canChat($user, $bookingId)) {
            return false;
        }
        DB::table('messages')->where('booking_id', $bookingId)
            ->where('sender_id', '!=', $user->id)->whereNull('read_at')
            ->update(['read_at' => now()]);

        return true;
    }

    // touch_seen(): records that the user is online, at most every 30 seconds.
    public function touchSeen(User $user): bool
    {
        return DB::table('profiles')->where('id', $user->id)
            ->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subSeconds(30)))
            ->update(['last_seen_at' => now()]) > 0;
    }
}
