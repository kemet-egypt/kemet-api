-- 04 orders: tables, keys and indexes for this part of the app.
-- Generated from the old database schema; every table below is the same shape it was.

create table "orders" (
  "id" uuid default gen_random_uuid() not null,
  "tourist_id" uuid not null,
  "trip_id" uuid,
  "currency" text default 'USD'::text not null,
  "fx_rate" numeric(12,6) default 1 not null,
  "subtotal_usd" numeric(12,2) not null,
  "fee_usd" numeric(12,2) not null,
  "total_usd" numeric(12,2) not null,
  "status" text default 'awaiting_payment'::text not null,
  "payment_provider" text default 'offline'::text,
  "payment_ref" text,
  "invoice_no" text not null,
  "created_at" timestamptz default now()
);

alter table "orders" add constraint "orders_pkey" PRIMARY KEY (id);
alter table "orders" add constraint "orders_tourist_id_fkey" FOREIGN KEY (tourist_id) REFERENCES users(id) ON DELETE CASCADE;
alter table "orders" add constraint "orders_trip_id_fkey" FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE SET NULL;


create table "bookings" (
  "id" uuid default gen_random_uuid() not null,
  "tourist_id" uuid not null,
  "listing_id" uuid not null,
  "starts_at" timestamptz,
  "ends_at" timestamptz,
  "total_usd" numeric(10,2),
  "platform_fee_usd" numeric(10,2),
  "status" text default 'requested'::text,
  "payment_ref" text,
  "created_at" timestamptz default now(),
  "order_id" uuid,
  "guests" integer default 1,
  "pickup_place" text,
  "dropoff_place" text,
  "pickup_time" text,
  "contact_phone" text,
  "driver_name" text,
  "vehicle_label" text,
  "respond_by" timestamptz,
  "decline_reason" text,
  "responded_at" timestamptz,
  "pay_by" timestamptz,
  "pay_reminded" boolean default false,
  "expire_reason" text,
  "trip_stage" text,
  "trip_stage_at" timestamptz,
  "code_verified" boolean default false not null,
  "rem24" boolean default false not null,
  "partner_nudged" boolean default false not null
);

alter table "bookings" add constraint "bookings_listing_id_fkey" FOREIGN KEY (listing_id) REFERENCES listings(id);
alter table "bookings" add constraint "bookings_order_id_fkey" FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL;
alter table "bookings" add constraint "bookings_pkey" PRIMARY KEY (id);
alter table "bookings" add constraint "bookings_tourist_id_fkey" FOREIGN KEY (tourist_id) REFERENCES users(id);

CREATE INDEX bookings_listing_id_idx ON public.bookings USING btree (listing_id);
CREATE INDEX bookings_tourist_id_idx ON public.bookings USING btree (tourist_id);

create table "booking_codes" (
  "booking_id" uuid not null,
  "code" text not null,
  "attempts" integer default 0 not null
);

alter table "booking_codes" add constraint "booking_codes_booking_id_fkey" FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE;
alter table "booking_codes" add constraint "booking_codes_pkey" PRIMARY KEY (booking_id);


create table "destination_bookings" (
  "id" uuid default gen_random_uuid() not null,
  "tourist_id" uuid not null,
  "destination" text not null,
  "visit_date" date not null,
  "slot" text not null,
  "guests" integer default 1,
  "status" text default 'requested'::text,
  "created_at" timestamptz default now()
);

alter table "destination_bookings" add constraint "destination_bookings_pkey" PRIMARY KEY (id);
alter table "destination_bookings" add constraint "destination_bookings_tourist_id_fkey" FOREIGN KEY (tourist_id) REFERENCES users(id) ON DELETE CASCADE;

CREATE INDEX destination_bookings_tourist_id_idx ON public.destination_bookings USING btree (tourist_id);

create table "reschedule_requests" (
  "id" uuid default gen_random_uuid() not null,
  "booking_id" uuid not null,
  "new_starts_at" timestamptz not null,
  "new_ends_at" timestamptz,
  "status" text default 'pending'::text not null,
  "reason" text,
  "created_at" timestamptz default now(),
  "decided_at" timestamptz
);

alter table "reschedule_requests" add constraint "reschedule_requests_booking_id_fkey" FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE;
alter table "reschedule_requests" add constraint "reschedule_requests_pkey" PRIMARY KEY (id);

