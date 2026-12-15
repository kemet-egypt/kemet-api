-- 01 people: tables, keys and indexes for this part of the app.
-- Generated from the old database schema; every table below is the same shape it was.

create table "profiles" (
  "id" uuid not null,
  "full_name" text,
  "phone" text,
  "nationality" text,
  "passport" text,
  "avatar_path" text,
  "role" text default 'tourist'::text not null,
  "created_at" timestamptz default now(),
  "email" text,
  "country" text,
  "first_name" text,
  "last_name" text,
  "chat_lang" text,
  "last_seen_at" timestamptz,
  "show_presence" boolean default true not null
);

alter table "profiles" add constraint "profiles_id_fkey" FOREIGN KEY (id) REFERENCES users(id) ON DELETE CASCADE;
alter table "profiles" add constraint "profiles_pkey" PRIMARY KEY (id);


create table "partners" (
  "id" uuid default gen_random_uuid() not null,
  "user_id" uuid not null,
  "category" text,
  "business_name" text,
  "city" text,
  "details" jsonb default '{}'::jsonb,
  "documents" jsonb default '{}'::jsonb,
  "status" text default 'pending'::text not null,
  "created_at" timestamptz default now(),
  "country" text,
  "phone" text,
  "description" text,
  "services" jsonb default '[]'::jsonb,
  "submitted_at" timestamptz,
  "reviewed_at" timestamptz,
  "review_note" text,
  "photo_path" text,
  "phone2" text,
  "id_name" text,
  "national_id" text,
  "address" jsonb default '{}'::jsonb,
  "wizard_step" integer default 0,
  "verified_at" timestamptz,
  "price_locked" boolean default false not null
);

alter table "partners" add constraint "partners_pkey" PRIMARY KEY (id);
alter table "partners" add constraint "partners_user_id_fkey" FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

CREATE INDEX partners_user_id_idx ON public.partners USING btree (user_id);
