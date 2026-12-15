-- Login accounts and the things around them: tokens, emailed codes, uploaded files.
-- Same columns the old auth service had, so the password hashes still work.

create table "users" (
  "id" uuid primary key default gen_random_uuid(),
  "email" text not null unique,
  "password" text not null,
  "email_verified_at" timestamptz,
  "remember_token" varchar(100),
  "created_at" timestamptz default now(),
  "updated_at" timestamptz default now()
);

-- A login token. Only its SHA-256 hash is stored, so a copy of the table cannot log in.
create table "api_tokens" (
  "id" uuid primary key default gen_random_uuid(),
  "user_id" uuid not null references "users"("id") on delete cascade,
  "token_hash" char(64) not null unique,
  "name" varchar(64) not null default 'web',
  "last_used_at" timestamptz,
  "expires_at" timestamptz,
  "created_at" timestamptz default now()
);

-- The six digit code we email when someone signs up (stored hashed, 15 minutes).
create table "email_otps" (
  "id" uuid primary key default gen_random_uuid(),
  "user_id" uuid not null references "users"("id") on delete cascade,
  "code" char(64) not null,
  "purpose" varchar(32) not null default 'signup',
  "expires_at" timestamptz not null,
  "consumed_at" timestamptz,
  "created_at" timestamptz default now()
);
create index "email_otps_user_id_purpose_index" on "email_otps" ("user_id", "purpose");

-- Files (photos, avatars, partner documents, attachments). Kept in the database because
-- free hosting gives no permanent disk; the API serves them back by bucket and path.
create table "storage_objects" (
  "id" uuid primary key default gen_random_uuid(),
  "bucket" varchar(40) not null,
  "path" varchar(191) not null,
  "mime" varchar(80) not null default 'application/octet-stream',
  "size" integer not null default 0,
  "owner_id" uuid,
  "data" text not null,   -- the file itself, base64 encoded
  "created_at" timestamptz default now(),
  unique ("bucket", "path")
);
