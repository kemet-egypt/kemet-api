<?php

// Invoice numbers must never repeat, not even after an order is deleted.
//
// The old code read the newest order and added one, so deleting the newest order handed its number
// to the next booking, and two orders placed in the same second could read the same value.
// A Postgres sequence fixes both: nextval() is atomic and never goes back, whatever is deleted.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared("CREATE SEQUENCE IF NOT EXISTS order_invoice_seq");

        // Start above the highest number already used, so nothing existing collides.
        // With no orders yet the first number is 000001; otherwise it continues from the highest.
        $max = (int) (DB::selectOne("
            SELECT COALESCE(MAX((regexp_replace(invoice_no, '\\D', '', 'g'))::bigint), 0) AS m
            FROM orders WHERE invoice_no IS NOT NULL
        ")->m ?? 0);
        DB::unprepared($max > 0
            ? "SELECT setval('order_invoice_seq', $max, true)"
            : "SELECT setval('order_invoice_seq', 1, false)");

        // The database itself refuses a repeat from now on.
        DB::unprepared("CREATE UNIQUE INDEX IF NOT EXISTS orders_invoice_no_key ON orders (invoice_no)");
    }

    public function down(): void
    {
        DB::unprepared("DROP INDEX IF EXISTS orders_invoice_no_key");
        DB::unprepared("DROP SEQUENCE IF EXISTS order_invoice_seq");
    }
};
