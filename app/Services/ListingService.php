<?php

namespace App\Services;

use App\Models\User;
use App\Support\Access;
use App\Support\Text;
use Illuminate\Support\Facades\DB;

// Everything the public pages ask about listings: search, price for a given day, the small
// social counters, reviews, and the partner-side actions (reply to a review, change the
// buffer between two bookings).
class ListingService
{
    // search_listings(p_q, p_limit): the search box. Each word is translated through the
    // synonym table first (so "hotel" also finds "stay"), then listings are scored.
    public function search(?string $q, ?int $limit): array
    {
        $q = Text::clean((string) $q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $expanded = [];
        foreach (preg_split('/\s+/', $q) ?: [] as $word) {
            $en = DB::table('search_synonyms')->where('term', $word)->value('en');
            $expanded[] = $en ?: $word;
        }
        $expanded = implode(' ', $expanded);

        $rows = DB::table('listings_ranked')->get();
        $scored = [];
        foreach ($rows as $r) {
            $all = Text::similarity($expanded, ($r->title ?? '').' '.($r->city ?? '').' '.($r->kind ?? '').' '.($r->description ?? ''));
            $main = Text::similarity($expanded, ($r->title ?? '').' '.($r->city ?? '').' '.($r->kind ?? ''));
            $best = max($all, $main);
            if ($best >= 0.45) {
                $scored[] = ['score' => $best, 'rank' => (float) $r->rank_score, 'row' => (array) $r];
            }
        }
        usort($scored, fn ($a, $b) => [$b['score'], $b['rank']] <=> [$a['score'], $a['rank']]);

        return array_map(fn ($s) => $s['row'], array_slice($scored, 0, min($limit ?: 60, 100)));
    }

    // eff_price(p_listing, p_day, p_base): the price after the partner's active rules.
    // Weekend, season and last-minute rules add or remove a percentage.
    public function effectivePrice(string $listingId, string $day, ?float $base): ?float
    {
        if ($base === null) {
            return null;
        }
        $locked = (bool) DB::table('listings')->where('id', $listingId)->value('price_locked');
        $sum = 0.0;
        if (! $locked) {
            $rules = DB::table('price_rules')->where('listing_id', $listingId)->where('active', 1)->get();
            $dow = (int) date('w', strtotime($day));   // 0 = Sunday
            foreach ($rules as $r) {
                $applies = match ($r->kind) {
                    'weekend' => in_array($dow, [5, 6], true),      // Friday, Saturday
                    'season' => $r->date_from && $r->date_to && $day >= $r->date_from && $day <= $r->date_to,
                    'last_minute' => $r->days_ahead !== null && $day >= date('Y-m-d')
                        && (strtotime($day) - strtotime(date('Y-m-d'))) / 86400 <= $r->days_ahead,
                    default => false,
                };
                if ($applies) {
                    $sum += (float) $r->pct;
                }
            }
        }
        $pct = max(-60, min(100, $sum));

        return round($base * (1 + $pct / 100), 2);
    }

    // listing_social(p_listing): views today, views this week, saves and bookings this week.
    public function social(string $listingId): array
    {
        $sample = DB::table('listings')->where('id', $listingId)
            ->whereRaw("coalesce(json_unquote(json_extract(attributes, '$.sample')), '') = 'true'")->exists();
        if ($sample) {
            return ['views_today' => 0, 'views_week' => 0, 'saves' => 0, 'booked_week' => 0];
        }

        return [
            'views_today' => (int) DB::table('listing_views_daily')->where('listing_id', $listingId)
                ->where('day', date('Y-m-d'))->value('n'),
            'views_week' => (int) DB::table('listing_views_daily')->where('listing_id', $listingId)
                ->where('day', '>', date('Y-m-d', strtotime('-7 days')))->sum('n'),
            'saves' => (int) DB::table('favorites as f')->join('users as u', 'u.id', '=', 'f.user_id')
                ->where('f.listing_id', $listingId)->where('u.email', 'not like', '%@example.invalid')->count(),
            'booked_week' => (int) DB::table('bookings as bo')->join('listings as l', 'l.id', '=', 'bo.listing_id')
                ->where('bo.listing_id', $listingId)
                ->where('bo.created_at', '>', now()->subDays(7))
                ->whereIn('bo.status', ['requested', 'confirmed', 'done'])
                ->whereRaw("coalesce(json_unquote(json_extract(l.attributes, '$.sample')), '') <> 'true'")
                ->count(),
        ];
    }

    // listing_reviews(p_listing): the newest 50 visible reviews with the first name only.
    public function reviews(string $listingId): array
    {
        return DB::table('reviews as r')->leftJoin('profiles as pr', 'pr.id', '=', 'r.tourist_id')
            ->where('r.listing_id', $listingId)->where('r.hidden', 0)
            ->orderByDesc('r.created_at')->limit(50)
            ->get(['r.id', 'r.rating', 'r.body', 'r.created_at', 'r.partner_reply',
                DB::raw("coalesce(nullif(substring_index(trim(pr.full_name), ' ', 1), ''), 'Guest') as name")])
            ->map(fn ($r) => (array) $r)->all();
    }

    // partner_reviews(p_partner): the same list for a partner's dashboard, with listing titles.
    public function partnerReviews(string $partnerId): array
    {
        return DB::table('reviews as r')->join('listings as l', 'l.id', '=', 'r.listing_id')
            ->leftJoin('profiles as pr', 'pr.id', '=', 'r.tourist_id')
            ->where('l.partner_id', $partnerId)->where('r.hidden', 0)
            ->orderByDesc('r.created_at')->limit(100)
            ->get(['r.id', 'r.rating', 'r.body', 'r.created_at', 'r.partner_reply', 'l.title', 'l.id as listing_id',
                DB::raw("coalesce(nullif(substring_index(trim(pr.full_name), ' ', 1), ''), 'Guest') as name")])
            ->map(fn ($r) => (array) $r)->all();
    }

    // partner_rating(p_partner): [average, count]
    public function partnerRating(string $partnerId): array
    {
        $row = DB::table('reviews as r')->join('listings as l', 'l.id', '=', 'r.listing_id')
            ->where('l.partner_id', $partnerId)->where('r.hidden', 0)
            ->selectRaw('coalesce(round(avg(r.rating), 2), 0) as avg, count(*) as n')->first();

        return [(float) ($row->avg ?? 0), (int) ($row->n ?? 0)];
    }

    // track_listing_view(p_listing): one view on the listing and on today's counter.
    public function trackView(string $listingId): bool
    {
        $ok = DB::table('listings')->where('id', $listingId)->where('active', 1)->increment('views');
        if ($ok) {
            $today = date('Y-m-d');
            $exists = DB::table('listing_views_daily')->where('listing_id', $listingId)->where('day', $today)->exists();
            $exists
                ? DB::table('listing_views_daily')->where('listing_id', $listingId)->where('day', $today)->increment('n')
                : DB::table('listing_views_daily')->insert(['listing_id' => $listingId, 'day' => $today, 'n' => 1]);
        }

        return (bool) $ok;
    }

    // set_buffer(p_listing, p_hours): hours kept free after each booking. Partner only.
    public function setBuffer(User $user, string $listingId, ?int $hours): void
    {
        $partnerId = Access::partnerId($user);
        $q = DB::table('listings')->where('id', $listingId);
        if ($partnerId) {
            $q->where('partner_id', $partnerId);
        }
        abort_if(! $partnerId || ! $q->exists(), 403, 'Listing not found');
        DB::table('listings')->where('id', $listingId)->update(['buffer_hours' => max(0, min(48, (int) $hours))]);
    }

    // reply_review(p_review, p_text): the partner answers a review once.
    public function replyReview(User $user, string $reviewId, ?string $text): void
    {
        $partnerId = Access::partnerId($user);
        $owns = $partnerId && DB::table('reviews as r')->join('listings as l', 'l.id', '=', 'r.listing_id')
            ->where('r.id', $reviewId)->where('l.partner_id', $partnerId)->exists();
        abort_if(! $owns, 403, 'Not your review');

        DB::table('reviews')->where('id', $reviewId)->update([
            'partner_reply' => ($t = trim((string) $text)) === '' ? null : mb_substr($t, 0, 800),
            'replied_at' => now(),
        ]);
    }
}
