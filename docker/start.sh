#!/bin/sh
# Runs the migrations once (they are safe to repeat), then starts Apache on the port the
# host gives us. If the database is not reachable the app still starts and reports it.
set -e
PORT="${PORT:-8080}"
sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf
php artisan config:clear || true
php artisan migrate --force || echo "migrate failed - check DB settings"
exec apache2-foreground
