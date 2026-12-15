<?php

namespace App\Services;

use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Live location during a trip, and the read-only link a tourist can send to family so they
// can follow the trip without an account.
class SharingService
{
    // share_location(b, p_lat, p_lng, p_acc, p_speed, p_head): the partner's phone reports
    // its position while the trip runs. Only the partner of a confirmed booking may.
    public function shareLocation(User $user, string $bookingId, $lat, $lng, $acc = null, $speed = null, $head = null): bool
    {
        abort_if($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180, 422, 'bad coordinates');

        $partnerId = Access::partnerId($user);
        $ok = $partnerId && DB::table('bookings as bk')->join('listings as l', 'l.id', '=', 'bk.listing_id')
            ->where('bk.id', $bookingId)->where('l.partner_id', $partnerId)->where('bk.status', 'confirmed')->exists();
        abort_unless($ok, 403, 'Location can be shared only by the partner of a confirmed booking');

        DB::table('live_locations')->updateOrInsert(
            ['booking_id' => $bookingId],
            ['lat' => $lat, 'lng' => $lng, 'accuracy_m' => $acc, 'speed_mps' => $speed, 'heading' => $head, 'updated_at' => now()]
        );

        return true;
    }

    // stop_sharing(b): the partner stops sending its position.
    public function stopSharing(User $user, string $bookingId): bool
    {
        $partnerId = Access::partnerId($user);
        if (! $partnerId) {
            return false;
        }
        $mine = DB::table('bookings as bk')->join('listings as l', 'l.id', '=', 'bk.listing_id')
            ->where('bk.id', $bookingId)->where('l.partner_id', $partnerId)->exists();
        if ($mine) {
            DB::table('live_locations')->where('booking_id', $bookingId)->delete();
        }

        return $mine;
    }

    // create_trip_share(p_booking, p_location): a link valid until six hours after the trip ends.
    public function createTripShare(User $user, string $bookingId, bool $withLocation = false): string
    {
        $booking = DB::table('bookings')->where('id', $bookingId)->where('tourist_id', $user->id)
            ->whereIn('status', ['confirmed', 'done'])->first();
        abort_if(! $booking, 404, 'Booking not found');

        DB::table('trip_shares')->where('booking_id', $bookingId)->delete();
        $token = (string) Str::uuid();
        $end = $booking->ends_at ?: ($booking->starts_at ?: now());
        DB::table('trip_shares')->insert([
            'token' => $token,
            'booking_id' => $bookingId,
            'expires_at' => date('Y-m-d H:i:s', max(time(), strtotime($end)) + 6 * 3600),
            'share_location' => $withLocation ? 1 : 0,
            'created_at' => now(),
        ]);

        return $token;
    }

    // shared_trip(p_token): what the family link shows. No account needed, nothing private.
    public function sharedTrip(string $token): ?array
    {
        $row = DB::table('trip_shares as s')
            ->join('bookings as b', 'b.id', '=', 's.booking_id')
            ->join('listings as l', 'l.id', '=', 'b.listing_id')
            ->where('s.token', $token)->where('s.expires_at', '>', now())
            ->whereIn('b.status', ['confirmed', 'done'])
            ->first(['b.id', 'b.trip_stage', 'b.starts_at', 'l.title', 'l.city', 's.expires_at', 's.share_location']);

        if (! $row) {
            return null;
        }

        $loc = null;
        if ($row->share_location) {
            $loc = DB::table('live_locations')->where('booking_id', $row->id)
                ->where('updated_at', '>', now()->subMinutes(10))->first();
        }

        return [
            'title' => $row->title,
            'city' => $row->city,
            'stage' => $row->trip_stage,
            'starts_at' => $row->starts_at,
            'expires_at' => $row->expires_at,
            'lat' => $loc ? round((float) $loc->lat, 3) : null,
            'lng' => $loc ? round((float) $loc->lng, 3) : null,
            'updated_at' => $loc->updated_at ?? null,
        ];
    }

    // stop_trip_share(p_booking): the tourist kills the link.
    public function stopTripShare(User $user, string $bookingId): bool
    {
        $mine = DB::table('bookings')->where('id', $bookingId)->where('tourist_id', $user->id)->exists();
        if ($mine) {
            DB::table('trip_shares')->where('booking_id', $bookingId)->delete();
        }

        return $mine;
    }
}
