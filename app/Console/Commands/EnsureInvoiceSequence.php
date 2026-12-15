<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Invoice numbers must never repeat, not even after an order is deleted.
//
// The old rule read the newest order and added one, so deleting the newest order handed its number to
// the next booking, and two orders placed in the same second could read the same value. A Postgres
// sequence fixes both: nextval() is atomic and never goes back, whatever is deleted.
//
// This runs at container start (docker/start.sh), not as a migration: the schema in this project is
// applied from database/schema, so the migrations table is empty and `migrate` stops on the first
// file (the tables already exist). A command that only touches these two objects is safe to repeat.
//
//   php artisan kemet:invoice-sequence
class EnsureInvoiceSequence extends Command
{
    protected $signature = 'kemet:invoice-sequence';

    protected $description = 'Create the invoice number sequence and the unique index, and renumber any duplicates';

    public function handle(): int
    {
        DB::unprepared('CREATE SEQUENCE IF NOT EXISTS order_invoice_seq');

        // Continue above the highest number already used, so nothing existing collides.
        $max = (int) (DB::selectOne("
            SELECT COALESCE(MAX((regexp_replace(invoice_no, '\\D', '', 'g'))::bigint), 0) AS m
            FROM orders WHERE invoice_no IS NOT NULL
        ")->m ?? 0);

        // Only move the counter forward; a second run must not pull it back.
        $current = (int) (DB::selectOne("SELECT last_value AS v, is_called FROM order_invoice_seq")->v ?? 0);
        if ($max > $current) {
            DB::unprepared("SELECT setval('order_invoice_seq', $max, true)");
        }

        // Keep the oldest order's number and give the later copies of the same number a fresh one.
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
        DB::unprepared('CREATE UNIQUE INDEX IF NOT EXISTS orders_invoice_no_key ON orders (invoice_no)');

        $this->info('invoice numbers: sequence ready, '.count($dupes).' duplicate(s) renumbered');

        return self::SUCCESS;
    }
}
