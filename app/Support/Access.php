<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

// Who is allowed to read and write each table.
//
// The old project had these rules inside the database as row level security policies.
// They now live here, in one file, because the API is the only way into the data: every
// request passes through this class before a row is read, written or deleted.
// Each method mirrors one policy of the old database (same names, same conditions).
class Access
{
    public static function isAdmin(?User $user): bool
    {
        return $user && optional($user->profile)->role === 'admin';
    }

    // The partner row that belongs to this user (a partner account), if any.
    public static function partnerId(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        return DB::table('partners')->where('user_id', $user->id)->value('id');
    }

    // can_chat(booking): the tourist of the booking, the partner who owns the listing,
    // or an admin. Used for chat, live location and message translations.
    public static function canChat(?User $user, ?string $bookingId): bool
    {
        if (! $user || ! $bookingId) {
            return false;
        }
        if (self::isAdmin($user)) {
            return true;
        }

        return DB::table('bookings as b')
            ->leftJoin('listings as l', 'l.id', '=', 'b.listing_id')
            ->leftJoin('partners as p', 'p.id', '=', 'l.partner_id')
            ->where('b.id', $bookingId)
            ->where(fn ($q) => $q->where('b.tourist_id', $user->id)->orWhere('p.user_id', $user->id))
            ->exists();
    }

    // Adds the row filter for a read (the USING part of a SELECT policy).
    public static function scopeRead(string $table, Builder $q, ?User $user): Builder
    {
        $admin = self::isAdmin($user);
        $uid = $user->id ?? null;
        $partnerId = self::partnerId($user);

        return match ($table) {
            // Anyone can read the public feed and the public partner cards.
            'public_partners', 'search_synonyms', 'platform_settings', 'listings_ranked' => $q,

            'listings' => $admin ? $q : $q->where(function ($w) use ($partnerId) {
                $w->where('active', 1);
                if ($partnerId) {
                    $w->orWhere('partner_id', $partnerId);
                }
            }),

            'profiles' => $admin ? $q : $q->where('id', $uid),
            'partners' => $admin ? $q : $q->where('user_id', $uid),

            'bookings' => $admin ? $q : $q->where(function ($w) use ($uid, $partnerId) {
                $w->where('tourist_id', $uid);
                if ($partnerId) {
                    $w->orWhereIn('listing_id', DB::table('listings')->select('id')->where('partner_id', $partnerId));
                }
            }),

            'orders', 'payment_attempts', 'refund_requests', 'destination_bookings' =>
                $admin ? $q : $q->where('tourist_id', $uid),

            'withdrawals' => $admin ? $q : $q->where('user_id', $uid),

            'messages' => $admin ? $q : $q->whereIn('booking_id', self::chatBookingIds($user)),
            'live_locations' => $admin ? $q : $q->whereIn('booking_id', self::chatBookingIds($user)),
            'message_translations' => $admin ? $q : $q->whereIn(
                'message_id', DB::table('messages')->select('id')->whereIn('booking_id', self::chatBookingIds($user))
            ),

            'notifications', 'notif_prefs', 'favorites', 'trips', 'saved_searches', 'chat_sessions', 'notif_prefs'
                => $q->where('user_id', $uid),

            'trip_items' => $q->whereIn('trip_id', DB::table('trips')->select('id')->where('user_id', $uid)),

            'reviews' => $admin ? $q : $q->where(function ($w) use ($uid) {
                $w->where('hidden', 0)->orWhere('tourist_id', $uid);
            }),

            'price_rules' => $admin ? $q : $q->where(function ($w) use ($partnerId) {
                $w->where('active', 1);
                if ($partnerId) {
                    $w->orWhereIn('listing_id', DB::table('listings')->select('id')->where('partner_id', $partnerId));
                }
            }),

            'availability_blocks' => $admin ? $q : $q->where(function ($w) use ($partnerId) {
                $w->whereIn('listing_id', DB::table('listings')->select('id')->where('active', 1));
                if ($partnerId) {
                    $w->orWhereIn('listing_id', DB::table('listings')->select('id')->where('partner_id', $partnerId));
                }
            }),

            'reports' => $admin ? $q : $q->where('reporter_id', $uid),
            // Both sides of a booking can read its reschedule requests: the traveller who
            // asked and the partner who has to answer it.
            'reschedule_requests' => $admin ? $q : $q->whereIn('booking_id', self::chatBookingIds($user)),

            'support_tickets' => $admin ? $q : $q->where('user_id', $uid),
            'support_messages' => $admin ? $q : $q->where('internal', 0)->whereIn(
                'ticket_id', DB::table('support_tickets')->select('id')->where('user_id', $uid)
            ),
            'support_translations' => $q->whereIn(
                'message_id', DB::table('support_messages')->select('id')->where('internal', 0)
            ),

            // The login table itself: admins only, and the API never returns the password
            // column because the site never asks for it.
            'users' => $admin ? $q : $q->where('id', $uid),

            'admin_audit', 'client_errors', 'contact_messages', 'support_canned' =>
                $admin ? $q : $q->whereRaw('1 = 0'),

            // Tables the browser never reads directly: they are only reached through the
            // RPC endpoints below (booking codes, trip share links, daily view counts).
            default => $q->whereRaw('1 = 0'),
        };
    }

    // Booking ids this user is allowed to chat in (tourist or partner owner).
    public static function chatBookingIds(?User $user)
    {
        if (! $user) {
            return DB::table('bookings')->select('id')->whereRaw('1 = 0');
        }
        $partnerId = self::partnerId($user);

        return DB::table('bookings')
            ->select('id')
            ->where(function ($w) use ($user, $partnerId) {
                $w->where('tourist_id', $user->id);
                if ($partnerId) {
                    $w->orWhereIn('listing_id', DB::table('listings')->select('id')->where('partner_id', $partnerId));
                }
            });
    }

    // Can this user insert this row into this table?
    public static function canInsert(string $table, ?User $user, array $row): bool
    {
        if (! $user) {
            return $table === 'client_errors';   // anonymous error reporting
        }
        if (self::isAdmin($user)) {
            return true;
        }
        $partnerId = self::partnerId($user);
        $uid = $user->id;

        return match ($table) {
            'favorites', 'trips', 'saved_searches', 'notif_prefs', 'chat_sessions', 'notifications'
                => ($row['user_id'] ?? null) === $uid,
            'trip_items' => DB::table('trips')->where('id', $row['trip_id'] ?? '')->where('user_id', $uid)->exists(),
            'profiles' => ($row['id'] ?? null) === $uid,
            'partners' => ($row['user_id'] ?? null) === $uid
                && in_array($row['status'] ?? 'draft', ['draft', 'under_review'], true),
            'listings' => $partnerId && ($row['partner_id'] ?? null) === $partnerId
                && self::partnerApproved($partnerId),
            'price_rules', 'availability_blocks' => $partnerId && DB::table('listings')
                ->where('id', $row['listing_id'] ?? '')->where('partner_id', $partnerId)->exists(),
            'messages' => ($row['sender_id'] ?? null) === $uid && self::canChat($user, $row['booking_id'] ?? null),
            'reviews' => ($row['tourist_id'] ?? null) === $uid && empty($row['hidden'])
                && DB::table('bookings')->where('id', $row['booking_id'] ?? '')
                    ->where('tourist_id', $uid)->where('status', 'done')->exists(),
            'reports' => ($row['reporter_id'] ?? null) === $uid,
            'destination_bookings' => ($row['tourist_id'] ?? null) === $uid,
            'client_errors' => true,
            default => false,
        };
    }

    // Adds the row filter for an update or delete (the USING part of those policies).
    public static function scopeWrite(string $table, Builder $q, ?User $user): Builder
    {
        if (! $user) {
            return $q->whereRaw('1 = 0');
        }
        if (self::isAdmin($user)) {
            return $q;
        }
        $uid = $user->id;
        $partnerId = self::partnerId($user);

        return match ($table) {
            'profiles' => $q->where('id', $uid),
            'partners' => $q->where('user_id', $uid)->whereIn('status', ['draft', 'under_review', 'rejected', 'changes_requested']),
            'listings', 'price_rules' => $partnerId
                ? $q->whereIn($table === 'listings' ? 'partner_id' : 'listing_id',
                    $table === 'listings' ? [$partnerId] : DB::table('listings')->select('id')->where('partner_id', $partnerId))
                : $q->whereRaw('1 = 0'),
            'favorites', 'trips', 'saved_searches', 'notif_prefs', 'chat_sessions',
            'notifications', 'withdrawals', 'reports', 'destination_bookings' => $q->where('user_id', $uid),
            'trip_items' => $q->whereIn('trip_id', DB::table('trips')->select('id')->where('user_id', $uid)),
            'bookings' => $q->where('tourist_id', $uid),
            'reviews' => $q->where('tourist_id', $uid),
            'orders', 'refund_requests', 'payment_attempts' => $q->whereRaw('1 = 0'),
            default => $q->whereRaw('1 = 0'),
        };
    }

    public static function partnerApproved(string $partnerId): bool
    {
        return DB::table('partners')->where('id', $partnerId)->where('status', 'approved')->exists();
    }
}
