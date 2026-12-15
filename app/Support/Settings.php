<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// The admin-editable settings, stored as one JSON row per key (fx rates, fees, hours).
class Settings
{
    public static function get(string $key, array $default = []): array
    {
        $raw = DB::table('platform_settings')->where('key', $key)->value('value');

        return $raw ? (json_decode($raw, true) ?: $default) : $default;
    }

    public static function feePercent(): float
    {
        return (float) (self::get('fees')['platform_fee_pct'] ?? 10);
    }

    public static function responseHours(): int
    {
        return (int) (self::get('booking')['response_hours'] ?? 24);
    }

    public static function payHours(): int
    {
        return (int) (self::get('booking')['pay_hours'] ?? 24);
    }
}
