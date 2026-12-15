<?php

namespace App\Support;

// Small text helpers for search. The old database used the Postgres "word_similarity"
// function; MySQL has no such function, so we score here in PHP instead: a share of the
// query that appears in the text, plus a bonus when the whole phrase appears as typed.
class Text
{
    public static function similarity(string $needle, string $haystack): float
    {
        $needle = self::clean($needle);
        $haystack = self::clean($haystack);
        if ($needle === '' || $haystack === '') {
            return 0.0;
        }
        if (str_contains($haystack, $needle)) {
            return 1.0;
        }

        $words = preg_split('/\s+/', $needle) ?: [];
        $hit = 0;
        foreach ($words as $w) {
            if ($w !== '' && str_contains($haystack, $w)) {
                $hit++;
            }
        }
        $share = $words ? $hit / count($words) : 0;

        // A little credit for letters in common, so "hurghada" still finds "Hurghada Bay".
        similar_text($needle, $haystack, $pct);

        return max($share, $pct / 100 * 0.6);
    }

    public static function clean(string $s): string
    {
        $s = mb_strtolower($s);

        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }
}
