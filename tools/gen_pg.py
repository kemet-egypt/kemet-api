#!/usr/bin/env python3
"""Write the Postgres schema for Kemet as plain SQL files, rebuilt from the dump of the
old database (columns, constraints, indexes) plus the four view definitions taken from the
old project's migrations. Output: database/schema/NN_name.sql in dependency order."""
import json, os, re

SRC = "/downloads/kemet-export"
REPO = "/downloads/kemet"
OUT = "/downloads/kemet-api/database/schema"

cols = json.load(open(f"{SRC}/columns.json"))
cons = json.load(open(f"{SRC}/constraints.json"))
idxs = json.load(open(f"{SRC}/indexes.json"))

by_table = {}
for c in cols:
    by_table.setdefault(c["table_name"], []).append(c)

def q(name):
    return '"' + name + '"'

def col_sql(c):
    t = c["udt_name"]
    m = {
        "uuid": "uuid", "text": "text", "varchar": "varchar", "bpchar": "char",
        "int2": "smallint", "int4": "integer", "int8": "bigint",
        "bool": "boolean", "float4": "real", "float8": "double precision",
        "timestamptz": "timestamptz", "timestamp": "timestamp", "date": "date",
        "jsonb": "jsonb", "json": "json", "_text": "text[]", "numeric": "numeric",
    }
    typ = m[t]
    if t == "numeric":
        p, s = c["numeric_precision"] or 10, c["numeric_scale"] or 2
        typ = f"numeric({p},{s})"
    if t == "varchar" and c["character_maximum_length"]:
        typ = f"varchar({c['character_maximum_length']})"
    out = f"  {q(c['column_name'])} {typ}"
    d = c["column_default"] or ""
    if "auth.uid()" in d:
        d = ""   # the old database filled this in from the logged-in user; the API does now
    if "nextval" in d:
        d = ""   # invoice numbers are made by the API now (KMT-000123), not by a sequence
    if d:
        out += f" default {d}"
    if c["is_nullable"] == "NO":
        out += " not null"
    return out

def table_sql(t):
    body = ",\n".join(col_sql(c) for c in by_table[t])
    return f"create table {q(t)} (\n{body}\n);\n"

def table_constraints(t):
    out = []
    for c in cons:
        if c["tbl"] != t or c["contype"] not in ("p", "u", "f"):
            continue
        d = c["def"].replace("REFERENCES auth.users", "REFERENCES users")
        out.append(f"alter table {q(t)} add constraint {q(c['conname'])} {d};")
    return "\n".join(out) + ("\n" if out else "")

def table_indexes(t):
    out = []
    for i in idxs:
        if i["tablename"] == t and "CREATE INDEX" in i["indexdef"]:
            out.append(i["indexdef"] + ";")
    return "\n".join(out) + ("\n" if out else "")

AUTH_SQL = """-- Login accounts and the things around them: tokens, emailed codes, uploaded files.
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
  "data" bytea not null,
  "created_at" timestamptz default now(),
  unique ("bucket", "path")
);
"""

GROUPS = [
    ("01_people", ["profiles", "partners"]),
    ("02_listings", ["listings", "price_rules", "availability_blocks", "listing_views_daily", "favorites"]),
    ("03_trips", ["trips", "trip_items"]),
    ("04_orders", ["orders", "bookings", "booking_codes", "destination_bookings", "reschedule_requests"]),
    ("05_chat", ["messages", "message_translations", "chat_sessions", "notifications", "notif_prefs", "trip_shares", "live_locations"]),
    ("06_money", ["payment_attempts", "refund_requests", "withdrawals", "platform_settings"]),
    ("07_reviews", ["reviews", "reports"]),
    ("08_support", ["support_tickets", "support_messages", "support_translations", "support_canned", "contact_messages"]),
    ("09_misc", ["saved_searches", "search_synonyms", "admin_audit", "client_errors"]),
]

os.makedirs(OUT, exist_ok=True)
open(os.path.join(OUT, "00_users.sql"), "w").write(AUTH_SQL)
for name, tables in GROUPS:
    parts = ["-- " + name.replace("_", " ") + ": tables, keys and indexes for this part of the app.",
             "-- Generated from the old database schema; every table below is the same shape it was.", ""]
    for t in tables:
        parts.append(table_sql(t))
        parts.append(table_constraints(t))
        parts.append(table_indexes(t))
    open(os.path.join(OUT, f"{name}.sql"), "w").write("\n".join(parts))

# ---- views: take the LAST definition of each from the old project's migrations ----
order = sorted(os.listdir(os.path.join(REPO, "supabase/migrations")))
files = [os.path.join(REPO, "schema.sql")] + [os.path.join(REPO, "supabase/migrations", f) for f in order]
views = {}
for f in files:
    if not os.path.isfile(f):
        continue
    txt = open(f, encoding="utf-8", errors="ignore").read()
    for m in re.finditer(r"create or replace view public\.(\w+) as(.*?);\s*(?=\n|$)", txt, re.I | re.S):
        views[m.group(1)] = m.group(0)
# normalise: drop grants and "public." prefixes so they run on the new database
sql = ["-- The four read-only views the site depends on: the ranked listing feed, the public",
       "-- partner cards, the partner reply speed and the finished-trips counter.",
       "--",
       "-- is_real_booking() decides whether a booking counts as a real trip: not a sample",
       "-- listing, and not a booking made by a test account. Sample data must never inflate",
       "-- a partner's public numbers.", "",
       """create or replace function is_real_booking(b uuid) returns boolean language sql stable as $$
  select exists (
    select 1 from bookings bo
    join listings l on l.id = bo.listing_id
    join users u on u.id = bo.tourist_id
    where bo.id = b
      and coalesce(l.attributes->>'sample', '') <> 'true'
      and u.email not ilike '%@example.invalid'
      and u.email not ilike '%@example.test'
  );
$$;""", ""]
for name in ["public_partners", "partner_reply_stats", "partner_trips", "listings_ranked"]:
    v = views.get(name)
    if not v:
        print("MISSING VIEW", name)
        continue
    v = re.sub(r"create or replace view public\.", "create or replace view ", v, flags=re.I)
    v = re.sub(r"from public\.", "from ", v)
    v = re.sub(r"join public\.", "join ", v)
    sql.append(v.strip().rstrip(";") + ";")
    sql.append("")
open(os.path.join(OUT, "10_views.sql"), "w").write("\n".join(sql))
print("wrote", len(GROUPS) + 1, "files; views:", list(views))
