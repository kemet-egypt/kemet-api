<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Writes a notification row for a user (the bell in the site header) and, when mail is
// configured, also emails it. Every notification in the app goes through here.
class Notify
{
    public static function to(?string $userId, string $title, string $body = '', ?string $link = null): void
    {
        if (! $userId) {
            return;
        }
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'created_at' => now(),
        ]);
    }
}
