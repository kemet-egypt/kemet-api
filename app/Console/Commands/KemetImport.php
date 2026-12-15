<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Copies the data exported from the old Supabase database into MySQL.
//
// How to use it:
//   php artisan kemet:import --path=/path/to/export
// The folder must hold auth_users.json and a data/ folder with one JSON file per table.
// Rows keep their original ids, so links between tables (a booking points at a listing,
// a listing points at a partner) stay correct without any remapping.
class KemetImport extends Command
{
    protected $signature = 'kemet:import {--path= : Folder holding the exported JSON files} {--fresh : Empty the tables first}';

    protected $description = 'Load the data exported from Supabase into the MySQL database';

    // Parents before children, so foreign keys are always satisfied.
    private array $order = [
        'profiles', 'partners', 'listings', 'price_rules', 'availability_blocks',
        'listing_views_daily', 'favorites', 'trips', 'trip_items', 'orders',
        'bookings', 'booking_codes', 'destination_bookings', 'reschedule_requests',
        'messages', 'message_translations', 'chat_sessions', 'notifications', 'notif_prefs',
        'trip_shares', 'live_locations', 'payment_attempts', 'refund_requests',
        'withdrawals', 'platform_settings', 'reviews', 'reports',
        'support_tickets', 'support_messages', 'support_translations', 'support_canned',
        'contact_messages', 'saved_searches', 'search_synonyms', 'admin_audit', 'client_errors',
    ];

    // Every column in the database that points at a login account.
    private array $userRefs = [
        'profiles' => 'id', 'partners' => 'user_id', 'bookings' => 'tourist_id',
        'orders' => 'tourist_id', 'reviews' => 'tourist_id', 'favorites' => 'user_id',
        'trips' => 'user_id', 'notifications' => 'user_id', 'notif_prefs' => 'user_id',
        'chat_sessions' => 'user_id', 'messages' => 'sender_id', 'support_tickets' => 'user_id',
        'support_messages' => 'sender_id', 'saved_searches' => 'user_id', 'withdrawals' => 'user_id',
        'reports' => 'reporter_id', 'destination_bookings' => 'tourist_id',
        'payment_attempts' => 'tourist_id', 'refund_requests' => 'tourist_id',
    ];

    public function handle(): int
    {
        $path = $this->option('path') ?: storage_path('app/import');
        if (! is_dir($path)) {
            $this->error("Export folder not found: $path");

            return self::FAILURE;
        }

        // The old database still holds a few rows whose parent row was deleted long ago
        // (a trip item whose trip is gone, a draft partner whose login was removed). They
        // are copied as they are, so the import cannot fail halfway; nothing in the app
        // reads them because their parent no longer exists. Foreign keys are switched back
        // on at the end.
        DB::statement('set foreign_key_checks=0');

        if ($this->option('fresh')) {
            foreach (array_reverse($this->order) as $table) {
                DB::table($table)->delete();
            }
            DB::table('api_tokens')->delete();
            DB::table('email_otps')->delete();
            DB::table('users')->delete();
        }

        // 1. Login accounts, including their password hashes, so nobody has to sign up again.
        $users = $this->read("$path/auth_users.json");
        $userRows = [];
        foreach ($users as $u) {
            $u = (array) $u;
            $userRows[] = [
                'id' => $u['id'],
                'email' => $u['email'],
                'password' => $u['encrypted_password'],
                'email_verified_at' => $this->ts($u['email_confirmed_at']),
                'created_at' => $this->ts($u['created_at']),
                'updated_at' => $this->ts($u['created_at']),
            ];
        }
        $this->insert('users', $userRows);
        $this->line('users: '.count($userRows));

        // A few old rows point at a login account that was deleted back then. We keep the
        // rows (the data has to survive) and give the missing account a placeholder login
        // that cannot be used, so the foreign keys stay valid.
        $known = array_column($userRows, 'id');
        $placeholders = [];
        foreach ($this->userRefs as $table => $column) {
            $rows = $this->read("$path/data/$table.json");
            foreach ($rows as $row) {
                $id = $row->$column ?? null;
                if ($id && ! in_array($id, $known, true)) {
                    $known[] = $id;
                    $placeholders[] = [
                        'id' => $id,
                        'email' => 'removed-'.$id.'@example.invalid',
                        'password' => bcrypt(bin2hex(random_bytes(16))),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
        }
        if ($placeholders) {
            $this->insert('users', $placeholders);
            $this->warn('placeholder logins for deleted accounts: '.count($placeholders));
        }

        // 2. Every other table, parents first.
        foreach ($this->order as $table) {
            $file = "$path/data/$table.json";
            if (! is_file($file)) {
                continue;
            }
            $rows = array_map(fn ($row) => $this->clean($row), $this->read($file));
            $this->insert($table, $rows);
            $this->line($table.': '.count($rows));
        }

        DB::statement('set foreign_key_checks=1');

        return self::SUCCESS;
    }

    private function read(string $file): array
    {
        if (! is_file($file)) {
            return [];
        }

        // Decoded as objects, not arrays, so an empty {} stays {} and an empty [] stays [].
        return json_decode(file_get_contents($file)) ?: [];
    }

    private function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    // Postgres values need small changes before MySQL accepts them: arrays become JSON,
    // timestamps lose the "T" and the timezone suffix, true/false become 1/0.
    private function clean($row): array
    {
        $row = (array) $row;
        foreach ($row as $key => $value) {
            if ($value instanceof \stdClass) {
                $row[$key] = json_encode($value, JSON_UNESCAPED_UNICODE);
                continue;
            }
            if (is_array($value)) {
                $row[$key] = json_encode($value, JSON_UNESCAPED_UNICODE);
            } elseif (is_bool($value)) {
                $row[$key] = $value ? 1 : 0;
            } elseif (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T/', $value)) {
                $row[$key] = $this->ts($value);
            }
        }

        return $row;
    }

    // 2026-11-28T06:02:30.781895+00:00 -> 2026-11-28 06:02:30 (UTC, which is what we store)
    private function ts(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        return Str::of($value)->replace('T', ' ')->substr(0, 19)->toString();
    }
}
