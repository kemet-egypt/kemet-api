-- 08 support: tables, keys and indexes for this part of the app.
-- Generated from the old database schema; every table below is the same shape it was.

create table "support_tickets" (
  "id" uuid default gen_random_uuid() not null,
  "user_id" uuid not null,
  "booking_id" uuid,
  "subject" text not null,
  "category" text default 'general'::text not null,
  "status" text default 'open'::text not null,
  "created_at" timestamptz default now() not null,
  "last_message_at" timestamptz default now() not null,
  "closed_at" timestamptz,
  "csat" integer,
  "csat_note" text,
  "dispute_pct_suggested" integer,
  "dispute_decision_pct" integer,
  "dispute_note" text,
  "decided_at" timestamptz
);

alter table "support_tickets" add constraint "support_tickets_booking_id_fkey" FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL;
alter table "support_tickets" add constraint "support_tickets_pkey" PRIMARY KEY (id);
alter table "support_tickets" add constraint "support_tickets_user_id_fkey" FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

CREATE INDEX support_tickets_user ON public.support_tickets USING btree (user_id, last_message_at DESC);

create table "support_messages" (
  "id" uuid default gen_random_uuid() not null,
  "ticket_id" uuid not null,
  "sender_id" uuid,
  "from_support" boolean default false not null,
  "internal" boolean default false not null,
  "system" boolean default false not null,
  "body" text default ''::text not null,
  "attach_path" text,
  "attach_name" text,
  "attach_type" text,
  "created_at" timestamptz default now() not null,
  "read_at" timestamptz,
  "src_lang" text
);

alter table "support_messages" add constraint "support_messages_pkey" PRIMARY KEY (id);
alter table "support_messages" add constraint "support_messages_sender_id_fkey" FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE SET NULL;
alter table "support_messages" add constraint "support_messages_ticket_id_fkey" FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE;

CREATE INDEX support_messages_idx ON public.support_messages USING btree (ticket_id, created_at);

create table "support_translations" (
  "message_id" uuid not null,
  "lang" text not null,
  "body" text not null,
  "created_at" timestamptz default now()
);

alter table "support_translations" add constraint "support_translations_message_id_fkey" FOREIGN KEY (message_id) REFERENCES support_messages(id) ON DELETE CASCADE;
alter table "support_translations" add constraint "support_translations_pkey" PRIMARY KEY (message_id, lang);


create table "support_canned" (
  "id" uuid default gen_random_uuid() not null,
  "title" text not null,
  "body" text not null,
  "created_at" timestamptz default now()
);

alter table "support_canned" add constraint "support_canned_pkey" PRIMARY KEY (id);


create table "contact_messages" (
  "id" uuid default gen_random_uuid() not null,
  "name" text not null,
  "email" text not null,
  "message" text not null,
  "created_at" timestamptz default now(),
  "handled" boolean default false
);

alter table "contact_messages" add constraint "contact_messages_pkey" PRIMARY KEY (id);

