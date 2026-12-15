#!/usr/bin/env python3
"""Generate Laravel migrations from the live Supabase schema dump (columns.json,
constraints.json, indexes.json). One migration file per domain group, so a reader
can follow the tables in the order the app uses them."""
import json, os, re

SRC = "/downloads/kemet-export"
OUT = "/downloads/kemet-api/database/migrations"

cols = json.load(open(f"{SRC}/columns.json"))
cons = json.load(open(f"{SRC}/constraints.json"))
idxs = json.load(open(f"{SRC}/indexes.json"))

by_table = {}
for c in cols:
    by_table.setdefault(c["table_name"], []).append(c)

pk = {}          # table -> list of pk columns
uniq = {}        # table -> list of unique column lists
fk = {}          # table -> list of (cols, reftable, refcols, ondelete)
for c in cons:
    d = c["def"]
    if c["contype"] == "p":
        m = re.match(r"PRIMARY KEY \((.*)\)", d)
        pk[c["tbl"]] = [x.strip() for x in m.group(1).split(",")]
    elif c["contype"] == "u":
        m = re.match(r"UNIQUE \((.*)\)", d)
        uniq.setdefault(c["tbl"], []).append([x.strip() for x in m.group(1).split(",")])
    elif c["contype"] == "f":
        m = re.match(r"FOREIGN KEY \((.*?)\) REFERENCES (.*?)\((.*?)\)( ON DELETE (\w+(?: \w+)?))?", d)
        if m:
            ref = m.group(2).replace("auth.users", "users").replace("public.", "")
            fk.setdefault(c["tbl"], []).append(
                ([x.strip() for x in m.group(1).split(",")], ref,
                 [x.strip() for x in m.group(3).split(",")], m.group(5)))

# plain (non-unique) indexes worth recreating
extra_idx = {}
for i in idxs:
    d = i["indexdef"]
    if "CREATE UNIQUE" in d or "CREATE INDEX" not in d:
        continue
    m = re.match(r"CREATE INDEX (\w+) ON public\.(\w+) USING btree \((.*)\)", d)
    if m:
        extra_idx.setdefault(m.group(2), []).append(
            (m.group(1), [x.strip().split(" ")[0] for x in m.group(3).split(",")]))

def col_type(c):
    u = c["udt_name"]
    if u == "uuid": return ("uuid", None)
    if u in ("text", "varchar", "bpchar"): return ("text", None)
    if u == "int2": return ("smallInteger", None)
    if u == "int4": return ("integer", None)
    if u == "int8": return ("bigInteger", None)
    if u == "bool": return ("boolean", None)
    if u == "float4": return ("float", None)
    if u == "float8": return ("double", None)
    if u == "numeric":
        p_, s_ = c["numeric_precision"] or 10, c["numeric_scale"] or 2
        return ("decimal", (min(p_, 20), min(s_, 6)))
    if u in ("timestamptz", "timestamp"): return ("timestamp", None)
    if u == "date": return ("date", None)
    if u in ("jsonb", "json", "_text"): return ("json", None)
    raise SystemExit("unmapped type " + u + " on " + c["table_name"] + "." + c["column_name"])

def col_default(c):
    """Turn a Postgres default into a Laravel ->default() call, or nothing when the
    application sets the value (uuid generation, invoice numbers, sequences)."""
    d = c["column_default"]
    if not d:
        return ""
    d = d.strip()
    if d in ("gen_random_uuid()",) or d.startswith("nextval"):
        return ""
    if d.startswith("'KMT-'"):
        return ""
    if d == "true":  return "->default(true)"
    if d == "false": return "->default(false)"
    if d in ("CURRENT_DATE", "now()"): return "->useCurrent()"
    m = re.fullmatch(r"(-?[0-9.]+)", d)
    if m: return "->default(" + m.group(1) + ")"
    m = re.fullmatch(r"'([^']*)'::(text|character varying|bpchar)", d)
    if m: return "->default('" + m.group(1).replace("'", "\\'") + "')"
    return ""

def indexed_cols(t):
    """Columns that appear in a primary key, unique constraint or index. MySQL needs a
    fixed length for those, so text columns there become VARCHAR(191)."""
    out = set(pk.get(t, []))
    for cols_ in uniq.get(t, []):
        out.update(cols_)
    for _, cols_ in extra_idx.get(t, []):
        out.update(cols_)
    return out

def emit_table(t):
    lines = []
    idx_cols = indexed_cols(t)
    pkc = pk.get(t, [])
    single_uuid_pk = len(pkc) == 1 and any(
        c["column_name"] == pkc[0] and c["udt_name"] == "uuid" for c in by_table[t])
    for c in by_table[t]:
        name = c["column_name"]
        if single_uuid_pk and name == pkc[0]:
            lines.append(f"            $table->uuid('{name}')->primary();")
            continue
        if len(pkc) == 1 and name == pkc[0] and c["udt_name"] == "int8":
            lines.append(f"            $table->bigIncrements('{name}');")
            continue
        kind, arg = col_type(c)
        null = "" if c["is_nullable"] == "NO" else "->nullable()"
        dflt = col_default(c)
        if kind == "text" and name in idx_cols:
            lines.append(f"            $table->string('{name}', 191){null}{dflt};")
            continue
        if kind == "decimal":
            lines.append(f"            $table->decimal('{name}', {arg[0]}, {arg[1]}){null}{dflt};")
        else:
            lines.append(f"            $table->{kind}('{name}'){null}{dflt};")
    if len(pkc) > 1:
        lines.append("            $table->primary([" + ", ".join(f"'{x}'" for x in pkc) + "]);")
    for cols_ in uniq.get(t, []):
        if cols_ == pkc:
            continue
        lines.append("            $table->unique([" + ", ".join(f"'{x}'" for x in cols_) + "]);")
    for i_name, i_cols in extra_idx.get(t, []):
        lines.append("            $table->index([" + ", ".join(f"'{x}'" for x in i_cols) + "]);")
    return "\n".join(lines)

def emit_fks(t):
    out = []
    for cols_, ref, refcols, ondel in fk.get(t, []):
        if len(cols_) != 1:
            continue
        c = cols_[0]
        # uuid keys are stored as char(36); foreign keys still work
        act = ""
        if ondel == "cascade": act = "->cascadeOnDelete()"
        elif ondel == "set null": act = "->nullOnDelete()"
        out.append(f"            $table->foreign('{c}')->references('{refcols[0]}')->on('{ref}'){act};")
    return "\n".join(out)

GROUPS = [
    ("000002", "Tourist profiles and partner (supplier) accounts", "people", ["profiles", "partners"]),
    ("000003", "Listings, prices, availability, favourites", "listings", ["listings", "price_rules", "availability_blocks", "listing_views_daily", "favorites"]),
    ("000004", "Trips and trip items", "trips", ["trips", "trip_items"]),
    ("000005", "Orders and bookings", "orders", ["orders", "bookings", "booking_codes", "destination_bookings", "reschedule_requests"]),
    ("000006", "Chat, notifications, live tracking", "chat", ["messages", "message_translations", "chat_sessions", "notifications", "notif_prefs", "trip_shares", "live_locations"]),
    ("000007", "Payments, refunds, withdrawals, settings", "money", ["payment_attempts", "refund_requests", "withdrawals", "platform_settings"]),
    ("000008", "Reviews and reports", "reviews", ["reviews", "reports"]),
    ("000009", "Support tickets and the contact form", "support", ["support_tickets", "support_messages", "support_translations", "support_canned", "contact_messages"]),
    ("000010", "Saved searches, synonyms, audit and error logs", "misc", ["saved_searches", "search_synonyms", "admin_audit", "client_errors"]),
]

os.makedirs(OUT, exist_ok=True)
written = []
for stamp, label, slug, tables in GROUPS:
    body = []
    for t in tables:
        if t not in by_table:
            continue
        body.append(f"        // {t}")
        body.append(f"        Schema::create('{t}', function (Blueprint $table) {{")
        body.append(emit_table(t))

        body.append("        });")
        fks = emit_fks(t)
        if fks:
            body.append(f"        // foreign keys for {t}")
            body.append(f"        Schema::table('{t}', function (Blueprint $table) {{")
            body.append(fks)
            body.append("        });")
    code = f"""<?php

// {label}
// Written by hand for the Kemet backend. Every table below exists in the
// production MySQL database; the column list matches the old Supabase schema.

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{{
    public function up(): void
    {{
{chr(10).join(x for x in body if x.strip() != '')}
    }}

    public function down(): void
    {{
""" + "".join(f"        Schema::dropIfExists('{t}');\n" for t in reversed(tables) if t in by_table) + """    }
};
"""
    name = f"2026_01_01_{stamp}_create_{slug}_tables.php"
    open(os.path.join(OUT, name), "w").write(code)
    written.append(name)
print("\n".join(written))
