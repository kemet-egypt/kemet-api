-- 06 money: tables, keys and indexes for this part of the app.
-- Generated from the old database schema; every table below is the same shape it was.

create table "payment_attempts" (
  "id" uuid default gen_random_uuid() not null,
  "order_id" uuid not null,
  "tourist_id" uuid not null,
  "provider" text default 'paymob'::text not null,
  "amount_cents" bigint not null,
  "currency" text not null,
  "status" text default 'created'::text not null,
  "provider_txn_id" text,
  "created_at" timestamptz default now()
);

alter table "payment_attempts" add constraint "payment_attempts_order_id_fkey" FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE;
alter table "payment_attempts" add constraint "payment_attempts_pkey" PRIMARY KEY (id);
alter table "payment_attempts" add constraint "payment_attempts_provider_txn_id_key" UNIQUE (provider_txn_id);


create table "refund_requests" (
  "id" uuid default gen_random_uuid() not null,
  "order_id" uuid not null,
  "tourist_id" uuid not null,
  "refund_pct" integer not null,
  "refund_usd" numeric(12,2) not null,
  "status" text default 'pending'::text not null,
  "note" text,
  "created_at" timestamptz default now(),
  "processed_at" timestamptz
);

alter table "refund_requests" add constraint "refund_requests_order_id_fkey" FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE;
alter table "refund_requests" add constraint "refund_requests_pkey" PRIMARY KEY (id);


create table "withdrawals" (
  "id" uuid default gen_random_uuid() not null,
  "partner_id" uuid not null,
  "user_id" uuid not null,
  "amount_usd" numeric(10,2) not null,
  "method" text not null,
  "account_name" text not null,
  "account_number" text not null,
  "bank_name" text,
  "status" text default 'requested'::text not null,
  "note" text,
  "created_at" timestamptz default now(),
  "processed_at" timestamptz
);

alter table "withdrawals" add constraint "withdrawals_partner_id_fkey" FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE;
alter table "withdrawals" add constraint "withdrawals_pkey" PRIMARY KEY (id);
alter table "withdrawals" add constraint "withdrawals_user_id_fkey" FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

CREATE INDEX withdrawals_user_idx ON public.withdrawals USING btree (user_id, created_at DESC);

create table "platform_settings" (
  "key" text not null,
  "value" jsonb not null,
  "updated_at" timestamptz default now()
);

alter table "platform_settings" add constraint "platform_settings_pkey" PRIMARY KEY (key);

