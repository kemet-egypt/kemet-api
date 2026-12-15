<?php

// Builds the whole database from the SQL files in database/schema.
//
// Why SQL files instead of the schema builder: this schema came from a running project and
// has Postgres-specific parts (jsonb columns, text arrays, the four views, the ranking
// expression). Keeping it as plain SQL means what runs is exactly what a reader can read,
// and the files are applied in this order so foreign keys always find their parent table.
//
//   php artisan migrate           builds an empty database
//   php artisan migrate:fresh     drops everything and builds it again
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Order matters: users first, then the tables that point at them, views last.
    private array $files = [
        '00_users.sql',
        '01_people.sql',
        '02_listings.sql',
        '03_trips.sql',
        '04_orders.sql',
        '05_chat.sql',
        '06_money.sql',
        '07_reviews.sql',
        '08_support.sql',
        '09_misc.sql',
        '10_views.sql',
    ];

    public function up(): void
    {
        foreach ($this->files as $file) {
            DB::unprepared(file_get_contents(database_path('schema/'.$file)));
        }
    }

    public function down(): void
    {
        DB::unprepared('drop schema public cascade; create schema public;');
    }
};
