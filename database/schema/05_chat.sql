-- 05 chat: tables, keys and indexes for this part of the app.
-- Generated from the old database schema; every table below is the same shape it was.

create table "messages" (
  "id" uuid default gen_random_uuid() not null,
  "booking_id" uuid not null,
  "sender_id" uuid not null,
  "body" text not null,
  "created_at" timestamptz default now(),
  "read_at" timestamptz,
  "src_lang" text,
  "kind" text default 'text'::text not null,
  "attach_path" text,
  "attach_name" text,
  "attach_type" text,
  "duration_s" integer,
  "lat" double precision,
  "lon" double precision
);

alter table "messages" add constraint "messages_booking_id_fkey" FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE;
alter table "messages" add constraint "messages_pkey" PRIMARY KEY (id);
alter table "messages" add constraint "messages_sender_id_fkey" FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE;

CREATE INDEX messages_booking_idx ON public.messages USING btree (booking_id, created_at);

create table "message_translations" (
  "message_id" uuid not null,
  "lang" text not null,
  "body" text not null,
  "created_at" timestamptz default now()
);

alter table "message_translations" add constraint "message_translations_message_id_fkey" FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE;
alter table "message_translations" add constraint "message_translations_pkey" PRIMARY KEY (message_id, lang);


create table "chat_sessions" (
  "id" uuid default gen_random_uuid() not null,
  "user_id" uuid not null,
  "title" text default 'Chat'::text not null,
  "messages" jsonb default '[]'::jsonb not null,
  "created_at" timestamptz default now() not null,
  "updated_at" timestamptz default now() not null
);

alter table "chat_sessions" add constraint "chat_sessions_pkey" PRIMARY KEY (id);
alter table "chat_sessions" add constraint "chat_sessions_user_id_fkey" FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

CREATE INDEX chat_sessions_user_idx ON public.chat_sessions USING btree (user_id, updated_at DESC);

create table "notifications" (
  "id" uuid default gen_random_uuid() not null,
  "user_id" uuid not null,
  "title" text not null,
  "body" text,
  "link" text,
  "read" boolean default false,
  "created_at" timestamptz default now(),
  "emailed_at" timestamptz
);

alter table "notifications" add constraint "notifications_pkey" PRIMARY KEY (id);
alter table "notifications" add constraint "notifications_user_id_fkey" FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;


create table "notif_prefs" (
  "user_id" uuid not null,
  "email_enabled" boolean default true not null,
  "push_enabled" boolean default true not null,
  "quiet_from" smallint,
  "quiet_to" smallint,
  "updated_at" timestamptz default now()
);

alter table "notif_prefs" add constraint "notif_prefs_pkey" PRIMARY KEY (user_id);
alter table "notif_prefs" add constraint "notif_prefs_user_id_fkey" FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;


create table "trip_shares" (
  "token" uuid default gen_random_uuid() not null,
  "booking_id" uuid not null,
  "expires_at" timestamptz not null,
  "created_at" timestamptz default now(),
  "share_location" boolean default false not null
);

alter table "trip_shares" add constraint "trip_shares_booking_id_fkey" FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE;
alter table "trip_shares" add constraint "trip_shares_pkey" PRIMARY KEY (token);


create table "live_locations" (
  "booking_id" uuid not null,
  "lat" double precision not null,
  "lng" double precision not null,
  "accuracy_m" real,
  "speed_mps" real,
  "heading" real,
  "updated_at" timestamptz default now() not null
);

alter table "live_locations" add constraint "live_locations_booking_id_fkey" FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE;
alter table "live_locations" add constraint "live_locations_pkey" PRIMARY KEY (booking_id);

