# Kemet API

The backend for the Kemet tourism marketplace, written in Laravel on Postgres.

This replaced a hosted backend (Supabase) with code we own: the tables, the login, the
endpoints the website calls, the file storage and the scheduled jobs are all in this repo.

## What is where

    database/schema/    the database, as plain SQL, applied in order (tables, keys, views)
    app/Models/         one class per table
    app/Support/        the shared pieces: who may read what, query parsing, settings, mail
    app/Services/       the business rules: listings, bookings, money, chat, support, sharing
    app/Http/           the endpoints: /api/db/{table}, /api/rpc/{name}, /api/auth, /api/storage
    routes/api.php      every route the website can call, in one file
    tools/              one-off scripts used to move the old data across

## Running it locally

    composer install
    cp .env.example .env && php artisan key:generate
    # fill DB_* with a Postgres database
    php artisan migrate
    php artisan serve

The website is a separate repo; it talks to this API through `js/api.js`.

## The rules that matter

- The API decides what a request may see. `app/Support/Access.php` holds those rules, one
  method per table, and every read and write passes through it.
- Money is never taken from the browser: prices come from the database, and the platform
  fee comes from `platform_settings`.
- Payments run against Paymob in test mode only.
