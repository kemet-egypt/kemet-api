#!/usr/bin/env python3
"""Generate Eloquent models from the schema dump: one model per table, with the
column list, the JSON/boolean/date casts and the key type filled in."""
import json, os, re

SRC = "/downloads/kemet-export"
OUT = "/downloads/kemet-api/app/Models"
cols = json.load(open(f"{SRC}/columns.json"))
cons = json.load(open(f"{SRC}/constraints.json"))

by_table = {}
for c in cols:
    by_table.setdefault(c["table_name"], []).append(c)
pk = {}
for c in cons:
    if c["contype"] == "p":
        m = re.match(r"PRIMARY KEY \((.*)\)", c["def"])
        pk[c["tbl"]] = [x.strip() for x in m.group(1).split(",")]

def singular(t):
    special = {
        "listing_views_daily": "ListingViewDaily", "admin_audit": "AdminAudit",
        "live_locations": "LiveLocation", "notif_prefs": "NotifPref",
        "platform_settings": "PlatformSetting", "search_synonyms": "SearchSynonym",
        "support_canned": "SupportCanned", "contact_messages": "ContactMessage",
        "message_translations": "MessageTranslation", "support_translations": "SupportTranslation",
        "availability_blocks": "AvailabilityBlock", "trip_shares": "TripShare",
        "saved_searches": "SavedSearch", "booking_codes": "BookingCode",
        "client_errors": "ClientError", "price_rules": "PriceRule",
        "listing_availability": "ListingAvailability",
    }
    if t in special:
        return special[t]
    if t.endswith("ies"): return t[:-3].title().replace("_", "") + "y"
    if t.endswith("ses") or t.endswith("xes"): return t[:-2].title().replace("_", "")
    if t.endswith("s"): return t[:-1].title().replace("_", "")
    return t.title().replace("_", "")

def studly(t):
    return "".join(w.capitalize() for w in t.split("_"))

os.makedirs(OUT, exist_ok=True)
skip = {"users", "api_tokens", "email_otps"}
for t, cs in by_table.items():
    if t in skip:
        continue
    name = singular(t)
    fill = [c["column_name"] for c in cs]
    pkc = pk.get(t, ["id"])
    has_updated = any(c["column_name"] == "updated_at" for c in cs)
    casts = []
    for c in cs:
        u = c["udt_name"]
        if u in ("jsonb", "json", "_text"): casts.append(f"        '{c['column_name']}' => 'array',")
        elif u == "bool": casts.append(f"        '{c['column_name']}' => 'boolean',")
        elif u == "numeric": casts.append(f"        '{c['column_name']}' => 'decimal:2',")
        elif u in ("timestamptz", "timestamp") and c["column_name"] not in ("created_at", "updated_at"):
            casts.append(f"        '{c['column_name']}' => 'datetime',")
        elif u == "date": casts.append(f"        '{c['column_name']}' => 'date',")
        elif u in ("int2", "int4", "int8") and c["column_name"] not in pkc:
            casts.append(f"        '{c['column_name']}' => 'integer',")
    keytype = "string" if len(pkc) == 1 and any(
        c["column_name"] == pkc[0] and c["udt_name"] == "uuid" for c in cs) else "int"
    body = f"""<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Concerns\\HasUuids;

// Table: {t}
// One row of {t}. The fillable list is exactly the columns in the database.
class {name} extends Model
{{
{"    use HasUuids;" + chr(10) if keytype == "string" else ""}    protected $table = '{t}';

    protected $primaryKey = '{pkc[0]}';

    public $incrementing = {"true" if keytype == "int" else "false"};

    protected $keyType = '{keytype}';

    public $timestamps = {"true" if has_updated else "false"};

    protected $fillable = [
""" + "".join(f"        '{f}',\n" for f in fill) + f"""    ];

    protected $casts = [
""" + "".join(x + "\n" for x in casts) + """    ];
}
"""
    open(os.path.join(OUT, name + ".php"), "w").write(body)
print("models:", len([t for t in by_table if t not in skip]))
