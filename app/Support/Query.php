<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

// Reads the query string the website sends and turns it into SQL conditions.
//
// The website speaks a small, PostgREST-like language, because that is what the old
// client used and it keeps the page code unchanged:
//   ?select=id,title,price_usd            which columns (or * for all)
//   &city=eq.Cairo                        filters: eq neq gt gte lt lte like ilike in is
//   &price_usd=not.is.null                the "not" prefix inverts a filter
//   &or=(title.ilike.*nile*,city.ilike.*nile*)   any of these may match
//   &order=rank_score.desc,created_at.asc ordering
//   &limit=24&offset=0                    paging
//   &single=1                             return one object instead of a list
class Query
{
    public const OPERATORS = ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'like', 'ilike', 'in', 'is'];

    // Apply every filter in the request to the query builder.
    public static function filters(Builder $q, array $params, array $allowed): void
    {
        foreach ($params as $key => $value) {
            if (in_array($key, ['select', 'order', 'limit', 'offset', 'single', 'count', 'head', 'or', 'and'], true)) {
                continue;
            }
            if (! in_array($key, $allowed, true)) {
                continue;   // ignore unknown columns instead of failing the whole page
            }
            $negate = false;
            if (str_starts_with($key, 'not.')) {
                $negate = true;
                $key = substr($key, 4);
            }
            self::applyOne($q, $key, (string) $value, $negate);
        }

        if (! empty($params['or'])) {
            // or=(a.ilike.*x*,b.ilike.*x*) -> where (a like x or b like x)
            $parts = array_filter(explode(',', trim((string) $params['or'], '()')));
            $q->where(function ($w) use ($parts, $allowed) {
                foreach ($parts as $part) {
                    $bits = explode('.', $part, 3);
                    if (count($bits) < 3 || ! in_array($bits[0], $allowed, true)) {
                        continue;
                    }
                    self::condition($w, $bits[0], $bits[1], $bits[2], false, 'or');
                }
            });
        }
    }

    private static function applyOne(Builder $q, string $column, string $raw, bool $negate): void
    {
        $bits = explode('.', $raw, 2);
        $op = $bits[0] ?? 'eq';
        $val = $bits[1] ?? '';
        self::condition($q, $column, $op, $val, $negate, 'and');
    }

    private static function condition(Builder $q, string $column, string $op, string $val, bool $negate, string $boolean): void
    {
        $method = $negate ? 'whereNot' : ($boolean === 'or' ? 'orWhere' : 'where');
        switch ($op) {
            case 'eq':    $q->$method($column, '=', $val); break;
            case 'neq':   $q->$method($column, '!=', $val); break;
            case 'gt':    $q->$method($column, '>', $val); break;
            case 'gte':   $q->$method($column, '>=', $val); break;
            case 'lt':    $q->$method($column, '<', $val); break;
            case 'lte':   $q->$method($column, '<=', $val); break;
            case 'like':  $q->$method($column, 'like', str_replace('*', '%', $val)); break;
            case 'ilike': $q->$method($column, 'ilike', str_replace('*', '%', $val)); break;
            case 'in':
                $list = array_map(fn ($v) => trim($v, '"'), explode(',', trim($val, '()')));
                $negate ? $q->whereNotIn($column, $list) : $q->whereIn($column, $list);
                break;
            case 'is':
                if ($val === 'null') {
                    $negate ? $q->whereNotNull($column) : $q->whereNull($column);
                } else {
                    $negate ? $q->where($column, '!=', $val === 'true' ? 1 : 0)
                            : $q->where($column, '=', $val === 'true' ? 1 : 0);
                }
                break;
        }
    }

    // order=rank_score.desc,created_at.asc
    public static function order(Builder $q, ?string $order, array $allowed): void
    {
        if (! $order) {
            return;
        }
        foreach (explode(',', $order) as $piece) {
            $bits = explode('.', trim($piece));
            if (! in_array($bits[0], $allowed, true)) {
                continue;
            }
            $q->orderBy($bits[0], ($bits[1] ?? 'asc') === 'desc' ? 'desc' : 'asc');
        }
    }
}
