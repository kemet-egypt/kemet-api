-- 09 misc: tables, keys and indexes for this part of the app.
-- Generated from the old database schema; every table below is the same shape it was.

create table "saved_searches" (
  "id" uuid default gen_random_uuid() not null,
  "user_id" uuid not null,
  "name" text not null,
  "kind" text,
  "city" text,
  "min_usd" numeric(10,2),
  "max_usd" numeric(10,2),
  "q" text,
  "alerts" boolean default true not null,
  "created_at" timestamptz default now()
);

alter table "saved_searches" add constraint "saved_searches_pkey" PRIMARY KEY (id);
alter table "saved_searches" add constraint "saved_searches_user_id_fkey" FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

CREATE INDEX saved_searches_user ON public.saved_searches USING btree (user_id);

create table "search_synonyms" (
  "term" text not null,
  "en" text not null
);

alter table "search_synonyms" add constraint "search_synonyms_pkey" PRIMARY KEY (term);


create table "admin_audit" (
  "id" bigint not null,
  "at" timestamptz default now(),
  "actor" uuid,
  "tbl" text,
  "row_id" text,
  "change" text
);

alter table "admin_audit" add constraint "admin_audit_pkey" PRIMARY KEY (id);


create table "client_errors" (
  "id" bigint not null,
  "at" timestamptz default now(),
  "page" text,
  "msg" text,
  "ua" text
);

alter table "client_errors" add constraint "client_errors_pkey" PRIMARY KEY (id);

