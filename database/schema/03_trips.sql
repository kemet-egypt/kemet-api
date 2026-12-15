-- 03 trips: tables, keys and indexes for this part of the app.
-- Generated from the old database schema; every table below is the same shape it was.

create table "trips" (
  "id" uuid default gen_random_uuid() not null,
  "user_id" uuid not null,
  "title" text default 'My trip'::text not null,
  "status" text default 'draft'::text not null,
  "created_at" timestamptz default now()
);

alter table "trips" add constraint "trips_pkey" PRIMARY KEY (id);
alter table "trips" add constraint "trips_user_id_fkey" FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;


create table "trip_items" (
  "id" uuid default gen_random_uuid() not null,
  "trip_id" uuid not null,
  "listing_id" uuid not null,
  "day" date not null,
  "nights" integer default 1 not null,
  "guests" integer default 1 not null,
  "note" text,
  "created_at" timestamptz default now()
);

alter table "trip_items" add constraint "trip_items_listing_id_fkey" FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE;
alter table "trip_items" add constraint "trip_items_pkey" PRIMARY KEY (id);
alter table "trip_items" add constraint "trip_items_trip_id_fkey" FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE;

CREATE INDEX trip_items_trip_idx ON public.trip_items USING btree (trip_id);
