-- The four read-only views the site depends on: the ranked listing feed, the public
-- partner cards, the partner reply speed and the finished-trips counter.
--
-- is_real_booking() decides whether a booking counts as a real trip: not a sample
-- listing, and not a booking made by a test account. Sample data must never inflate
-- a partner's public numbers.

create or replace function is_real_booking(b uuid) returns boolean language sql stable as $$
  select exists (
    select 1 from bookings bo
    join listings l on l.id = bo.listing_id
    join users u on u.id = bo.tourist_id
    where bo.id = b
      and coalesce(l.attributes->>'sample', '') <> 'true'
      and u.email not ilike '%@example.invalid'
      and u.email not ilike '%@example.test'
  );
$$;

create or replace view public_partners as
  select id, business_name, city, category, photo_path, true as verified
  from partners where status = 'approved';

create or replace view partner_reply_stats as
  select l.partner_id, count(*)::int as replied, round(avg(extract(epoch from (b.responded_at - b.created_at)) / 3600)::numeric, 1) as avg_hours
  from bookings b join listings l on l.id = b.listing_id
  where b.responded_at is not null and b.status in ('confirmed','declined','done') and b.created_at > now() - interval '90 days'
  group by l.partner_id;

create or replace view partner_trips as
  select l.partner_id, (count(*))::integer as trips_done
  from bookings b join listings l on l.id = b.listing_id
  where b.status = 'done' and public.is_real_booking(b.id) group by l.partner_id;

create or replace view listings_ranked as
SELECT l.id, l.partner_id, l.kind, l.title, l.description, l.city, l.price_usd, l.price_unit, l.attributes, l.photos, l.active, l.created_at, l.lat, l.lng, l.rating_avg, l.rating_count, l.price_locked, l.views, l.sort_order,
 (pp.id IS NOT NULL AND coalesce(l.attributes->>'sample','') <> 'true') AS p_verified,
 rs.avg_hours AS reply_hours, COALESCE(rs.replied, 0) AS replied_n,
 ((COALESCE(rs.replied, 0) >= 2) AND (rs.avg_hours <= (6)::numeric) AND coalesce(l.attributes->>'sample','') <> 'true') AS fast_reply,
 (((((( CASE WHEN (pp.id IS NOT NULL) THEN 30 ELSE 0 END)::numeric + CASE WHEN (COALESCE(l.rating_count, 0) > 0) THEN ((l.rating_avg * (8)::numeric) + (LEAST(l.rating_count, 20))::numeric) ELSE (0)::numeric END) + ( CASE WHEN ((COALESCE(rs.replied, 0) >= 2) AND (rs.avg_hours <= (6)::numeric)) THEN 12 ELSE 0 END)::numeric) + ( CASE WHEN (cardinality(COALESCE(l.photos, '{}'::text[])) > 0) THEN 10 ELSE '-25'::integer END)::numeric) + ( CASE WHEN (l.price_usd IS NOT NULL) THEN 10 ELSE '-25'::integer END)::numeric) + GREATEST((0)::numeric, ((10)::numeric - ((EXTRACT(epoch FROM (now() - l.created_at)) / (86400)::numeric) / (6)::numeric)))) AS rank_score,
 CASE WHEN coalesce(l.attributes->>'sample','') = 'true' THEN 0 ELSE COALESCE(pt.trips_done, 0) END AS trips_done,
 ((COALESCE(l.rating_count, 0) >= 3) AND (l.rating_avg >= 4.7) AND coalesce(l.attributes->>'sample','') <> 'true') AS top_rated
FROM (((listings l LEFT JOIN public_partners pp ON ((pp.id = l.partner_id))) LEFT JOIN partner_reply_stats rs ON ((rs.partner_id = l.partner_id))) LEFT JOIN partner_trips pt ON ((pt.partner_id = l.partner_id)))
WHERE l.active;
