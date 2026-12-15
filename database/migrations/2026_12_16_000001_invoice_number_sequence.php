<?php

// Invoice numbers must never repeat, not even after an order is deleted.
//
// The old code read the newest order and added one, so deleting the newest order handed its number
// to the next booking, and two orders placed in the same second could read the same value.
// A Postgres sequence fixes both: nextval() is atomic and never goes back, whatever is deleted.
//
// The old rule may already have produced duplicates in existing data, and the unique index cannot be
// created while they are there, so the later copies are given a fresh number first.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared("CREATE SEQUENCE IF NOT EXISTS order_invoice_seq");

        // Continue above the highest number already used, so nothing existing collides.
        // With no orders yet the first number is 000001.
        $max = (int) (DB::selectOne("
            SELECT COALESCE(MAX((regexp_replace(invoice_no, '\\D', '', 'g'))::bigint), 0) AS m
            FROM orders WHERE invoice_no IS NOT NULL
        ")->m ?? 0);
        DB::unprepared($max > 0
            ? "SELECT setval('order_invoice_seq', $max, true)"
            : "SELECT setval('order_invoice_seq', 1, false)");

        // Keep the oldest order's number, renumber the later copies of the same number.
        $dupes = DB::select("
            SELECT id FROM (
                SELECT id, row_number() OVER (PARTITION BY invoice_no ORDER BY created_at, id) AS rn
                FROM orders WHERE invoice_no IS NOT NULL
            ) t WHERE rn > 1
        ");
        foreach ($dupes as $row) {
            $n = (int) DB::selectOne("SELECT nextval('order_invoice_seq') AS n")->n;
            DB::table('orders')->where('id', $row->id)
                ->update(['invoice_no' => 'KMT-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT)]);
        }

        // The database itself refuses a repeat from now on.
        DB::unprepared("CREATE UNIQUE INDEX IF NOT EXISTS orders_invoice_no_key ON orders (invoice_no)");
    }

    public function down(): void
    {
        DB::unprepared("DROP INDEX IF EXISTS orders_invoice_no_key");
        DB::unprepared("DROP SEQUENCE IF EXISTS order_invoice_seq");
    }
};
