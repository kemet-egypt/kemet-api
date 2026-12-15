-- 02 listings: tables, keys and indexes for this part of the app.
-- Generated from the old database schema; every table below is the same shape it was.

create table "listings" (
  "id" uuid default gen_random_uuid() not null,
  "partner_id" uuid not null,
  "kind" text not null,
  "title" text not null,
  "description" text,
  "city" text,
  "price_usd" numeric(10,2),
  "price_unit" text default 'per_booking'::text,
  "attributes" jsonb default '{}'::jsonb,
  "photos" text[] default '{}'::text[],
  "active" boolean default false,
  "created_at" timestamptz default now(),
  "lat" double precision,
  "lng" double precision,
  "rating_avg" numeric(3,2) default 0,
  "rating_count" integer default 0,
  "price_locked" boolean default false not null,
  "views" integer default 0 not null,
  "sort_order" integer default 0 not null,
  "buffer_hours" integer default 0 not null
);

alter table "listings" add constraint "listings_partner_id_fkey" FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE;
alter table "listings" add constraint "listings_pkey" PRIMARY KEY (id);

CREATE INDEX listings_active_idx ON public.listings USING btree (active) WHERE active;
CREATE INDEX listings_partner_id_idx ON public.listings USING btree (partner_id);

create table "price_rules" (
  "id" uuid default gen_random_uuid() not null,
  "listing_id" uuid not null,
  "kind" text not null,
  "pct" numeric(10,2) not null,
  "date_from" date,
  "date_to" date,
  "days_ahead" integer,
  "active" boolean default true not null,
  "created_at" timestamptz default now()
);

alter table "price_rules" add constraint "price_rules_listing_id_fkey" FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE;
alter table "price_rules" add constraint "price_rules_pkey" PRIMARY KEY (id);


create table "availability_blocks" (
  "id" uuid default gen_random_uuid() not null,
  "listing_id" uuid not null,
  "start_date" date not null,
  "end_date" date not null,
  "reason" text,
  "created_at" timestamptz default now()
);

alter table "availability_blocks" add constraint "availability_blocks_listing_id_fkey" FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE;
alter table "availability_blocks" add constraint "availability_blocks_pkey" PRIMARY KEY (id);

CREATE INDEX availability_blocks_listing_idx ON public.availability_blocks USING btree (listing_id, start_date, end_date);

create table "listing_views_daily" (
  "listing_id" uuid not null,
  "day" date default CURRENT_DATE not null,
  "n" integer default 0 not null
);

alter table "listing_views_daily" add constraint "listing_views_daily_listing_id_fkey" FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE;
alter table "listing_views_daily" add constraint "listing_views_daily_pkey" PRIMARY KEY (listing_id, day);


create table "favorites" (
  "user_id" uuid not null,
  "listing_id" uuid not null,
  "created_at" timestamptz default now(),
  "reminded_at" timestamptz
);

alter table "favorites" add constraint "favorites_listing_id_fkey" FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE;
alter table "favorites" add constraint "favorites_pkey" PRIMARY KEY (user_id, listing_id);
alter table "favorites" add constraint "favorites_user_id_fkey" FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

