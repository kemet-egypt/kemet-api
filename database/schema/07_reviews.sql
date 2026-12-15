-- 07 reviews: tables, keys and indexes for this part of the app.
-- Generated from the old database schema; every table below is the same shape it was.

create table "reviews" (
  "id" uuid default gen_random_uuid() not null,
  "listing_id" uuid not null,
  "booking_id" uuid,
  "tourist_id" uuid not null,
  "rating" integer not null,
  "body" text,
  "created_at" timestamptz default now(),
  "hidden" boolean default false not null,
  "hidden_reason" text,
  "partner_reply" text,
  "replied_at" timestamptz
);

alter table "reviews" add constraint "reviews_booking_id_fkey" FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL;
alter table "reviews" add constraint "reviews_booking_id_key" UNIQUE (booking_id);
alter table "reviews" add constraint "reviews_listing_id_fkey" FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE;
alter table "reviews" add constraint "reviews_pkey" PRIMARY KEY (id);
alter table "reviews" add constraint "reviews_tourist_id_fkey" FOREIGN KEY (tourist_id) REFERENCES users(id) ON DELETE CASCADE;

CREATE INDEX reviews_listing_idx ON public.reviews USING btree (listing_id);

create table "reports" (
  "id" uuid default gen_random_uuid() not null,
  "reporter_id" uuid not null,
  "target_type" text not null,
  "target_id" text not null,
  "reason" text not null,
  "status" text default 'open'::text not null,
  "created_at" timestamptz default now()
);

alter table "reports" add constraint "reports_pkey" PRIMARY KEY (id);
alter table "reports" add constraint "reports_reporter_id_fkey" FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE;

