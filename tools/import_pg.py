#!/usr/bin/env python3
"""Copy the data exported from the old database into Postgres (Neon).

Usage: python3 tools/import_pg.py /path/to/export "postgresql://..."
The folder holds auth_users.json and data/<table>.json. Rows keep their ids, so the links
between tables (a booking points at a listing, a listing at a partner) stay correct.
"""
import json, sys, os
import psycopg
from psycopg.types.json import Jsonb

ORDER = ["profiles", "partners", "listings", "price_rules", "availability_blocks",
         "listing_views_daily", "favorites", "trips", "trip_items", "orders", "bookings",
         "booking_codes", "destination_bookings", "reschedule_requests", "messages",
         "message_translations", "chat_sessions", "notifications", "notif_prefs",
         "trip_shares", "live_locations", "payment_attempts", "refund_requests",
         "withdrawals", "platform_settings", "reviews", "reports", "support_tickets",
         "support_messages", "support_translations", "support_canned", "contact_messages",
         "saved_searches", "search_synonyms", "admin_audit", "client_errors"]

USER_REFS = {"profiles": "id", "partners": "user_id", "bookings": "tourist_id", "orders": "tourist_id",
             "reviews": "tourist_id", "favorites": "user_id", "trips": "user_id",
             "notifications": "user_id", "notif_prefs": "user_id", "chat_sessions": "user_id",
             "messages": "sender_id", "support_tickets": "user_id", "support_messages": "sender_id",
             "saved_searches": "user_id", "withdrawals": "user_id", "reports": "reporter_id",
             "destination_bookings": "tourist_id", "payment_attempts": "tourist_id",
             "refund_requests": "tourist_id"}

def load(path):
    with open(path) as f:
        return json.load(f)

def columns(cur, table):
    cur.execute("""select column_name, data_type, udt_name from information_schema.columns
                   where table_schema='public' and table_name=%s order by ordinal_position""", (table,))
    return {r[0]: (r[1], r[2]) for r in cur.fetchall()}

def insert(cur, table, rows):
    if not rows:
        return 0
    cols = columns(cur, table)
    keys = [k for k in rows[0].keys() if k in cols]
    placeholders = ", ".join(["%s"] * len(keys))
    sql = f'insert into "{table}" (' + ", ".join(f'"{k}"' for k in keys) + f") values ({placeholders}) on conflict do nothing"
    values = []
    for row in rows:
        vals = []
        for k in keys:
            v = row[k]
            kind, udt = cols[k]
            if udt in ("jsonb", "json") and v is not None:
                v = Jsonb(v)
            elif udt == "_text" and v is not None:
                v = list(v)
            elif kind == "boolean" and v is not None:
                v = bool(v)
            vals.append(v)
        values.append(tuple(vals))
    try:
        cur.executemany(sql, values)
        return len(values)
    except psycopg.errors.ForeignKeyViolation:
        # A few old rows point at a parent that was deleted years ago. They cannot exist in
        # the new database (the foreign keys are enforced), so they are skipped and counted.
        cur.connection.rollback()
        kept, skipped = 0, 0
        for v in values:
            try:
                with cur.connection.transaction():   # a savepoint per row
                    cur.execute(sql, v)
                kept += 1
            except psycopg.errors.ForeignKeyViolation:
                skipped += 1
        if skipped:
            print(f"  skipped {skipped} orphan row(s) in {table}")
        return kept

def main():
    path, url = sys.argv[1], sys.argv[2]
    with psycopg.connect(url, connect_timeout=30) as conn:
        with conn.cursor() as cur:
            users = load(os.path.join(path, "auth_users.json"))
            rows = [{"id": u["id"], "email": u["email"], "password": u["encrypted_password"],
                     "email_verified_at": u["email_confirmed_at"], "created_at": u["created_at"],
                     "updated_at": u["created_at"]} for u in users]
            print("users:", insert(cur, "users", rows))
            conn.commit()

            # Rows that point at a deleted login get a placeholder account so the foreign
            # keys hold; the address cannot receive mail and the password is unusable.
            known = {u["id"] for u in users}
            extra = []
            for table, col in USER_REFS.items():
                f = os.path.join(path, "data", f"{table}.json")
                if not os.path.isfile(f):
                    continue
                for row in load(f):
                    uid = row.get(col)
                    if uid and uid not in known:
                        known.add(uid)
                        extra.append({"id": uid, "email": f"removed-{uid}@example.invalid",
                                      "password": "!", "created_at": None, "updated_at": None})
            if extra:
                print("placeholder logins:", insert(cur, "users", extra))
                conn.commit()

            for table in ORDER:
                f = os.path.join(path, "data", f"{table}.json")
                if not os.path.isfile(f):
                    continue
                n = insert(cur, table, load(f))
                conn.commit()
                print(f"{table}: {n}")

if __name__ == "__main__":
    main()
