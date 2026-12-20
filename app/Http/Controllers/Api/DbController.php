<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Access;
use App\Support\Query;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The data endpoints the website talks to: one small REST surface for every table.
//
//   GET    /api/db/{table}      list rows (filters, ordering and paging in the query string)
//   POST   /api/db/{table}      insert one row
//   PATCH  /api/db/{table}      update the rows the filters select
//   DELETE /api/db/{table}      delete the rows the filters select
//
// Nothing is hard-coded per table: the column list comes from the database itself and
// the permission rules come from App\Support\Access, so a table that is not listed there
// is closed by default.
class DbController extends Controller
{
    // Tables the browser may reach, and the tables they can pull in with one query
    // (for example bookings?select=id,listings(title) reads the listing of each booking).
    private array $relations = [
        'bookings' => ['listings' => ['table' => 'listings', 'fk' => 'listing_id', 'owner' => 'id']],
        'orders' => ['trips' => ['table' => 'trips', 'fk' => 'trip_id', 'owner' => 'id']],
        'trip_items' => ['listings' => ['table' => 'listings', 'fk' => 'listing_id', 'owner' => 'id']],
        'reviews' => ['listings' => ['table' => 'listings', 'fk' => 'listing_id', 'owner' => 'id']],
        'listings' => ['partners' => ['table' => 'partners', 'fk' => 'partner_id', 'owner' => 'id']],
        'support_messages' => ['support_tickets' => ['table' => 'support_tickets', 'fk' => 'ticket_id', 'owner' => 'id']],
    ];

    public function index(Request $request, string $table)
    {
        $columns = $this->columns($table);
        if (! $columns) {
            return response()->json(['message' => "Unknown table: $table"], 404);
        }

        $select = $this->parseSelect($request->query('select', '*'), $columns, $table);

        $q = DB::table($table);
        Access::scopeRead($table, $q, $request->user());
        Query::filters($q, $request->query(), $columns);
        Query::order($q, $request->query('order'), $columns);

        $total = null;
        if ($request->query('count') === 'exact' || $request->query('head') === '1') {
            $total = (clone $q)->count();
        }

        if ($request->query('head') === '1') {
            return response()->json([], 200)->header('X-Total-Count', (string) $total);
        }

        if (! $request->query('order')) {
            // Newest first by default, which is what every list on the site expects.
            if (in_array('created_at', $columns, true)) {
                $q->orderByDesc('created_at');
            } elseif (in_array('id', $columns, true)) {
                $q->orderBy('id');
            }
        }

        $limit = min((int) $request->query('limit', 1000), 1000);
        $offset = max((int) $request->query('offset', 0), 0);
        $rows = $q->limit($limit)->offset($offset)->get($select['columns']);

        $out = $rows->map(fn ($r) => $this->decode($table, (array) $r))->all();
        $out = $this->attachRelations($out, $select['relations'], $request->user());

        if ($request->query('single') === '1') {
            return response()->json($out[0] ?? null);
        }

        $response = response()->json($out);
        if ($total !== null) {
            $response->header('X-Total-Count', (string) $total);
        }

        return $response;
    }

    public function store(Request $request, string $table)
    {
        $columns = $this->columns($table);
        if (! $columns) {
            return response()->json(['message' => "Unknown table: $table"], 404);
        }

        $row = array_intersect_key($this->body($request), array_flip($columns));
        if (! Access::canInsert($table, $request->user(), $row)) {
            return response()->json(['message' => 'Not allowed'], 403);
        }
        $row = $this->encode($row);
        if (! isset($row['id']) && in_array('id', $columns, true)) {
            $row['id'] = (string) \Illuminate\Support\Str::uuid();
        }
        if (in_array('created_at', $columns, true) && empty($row['created_at'])) {
            $row['created_at'] = now();
        }

        if ($request->query('upsert') === '1') {
            // Same row, same key: overwrite the columns we were given.
            DB::table($table)->updateOrInsert(['id' => $row['id']], $row);
        } else {
            DB::table($table)->insert($row);
        }
        // Tables like favorites have a composite key and no id column, so there is nothing to
        // read back; returning the row we wrote is enough and keeps the call from failing.
        if (! in_array('id', $columns, true)) {
            return response()->json($row, 201);
        }

        $fresh = DB::table($table)->where('id', $row['id'])->first();

        return response()->json($fresh ? $this->decode($table, (array) $fresh) : $row, 201);
    }

    public function update(Request $request, string $table)
    {
        $columns = $this->columns($table);
        if (! $columns) {
            return response()->json(['message' => "Unknown table: $table"], 404);
        }

        $q = DB::table($table);
        Access::scopeWrite($table, $q, $request->user());
        Query::filters($q, $request->query(), $columns);

        $values = $this->encode(array_intersect_key($this->body($request), array_flip($columns)));
        if (! $values) {
            return response()->json(['message' => 'Nothing to update'], 422);
        }
        $q->update($values);

        return response()->json(['updated' => true]);
    }

    public function destroy(Request $request, string $table)
    {
        $columns = $this->columns($table);
        if (! $columns) {
            return response()->json(['message' => "Unknown table: $table"], 404);
        }

        $q = DB::table($table);
        Access::scopeWrite($table, $q, $request->user());
        Query::filters($q, $request->query(), $columns);
        $q->delete();

        return response()->json(['deleted' => true]);
    }

    // Only the request body is data to write. The query string carries the filters
    // (?id=eq.…), so it must never end up in the columns being updated.
    private function body(Request $request): array
    {
        return $request->isJson() ? (array) $request->json()->all() : $request->request->all();
    }

    // Postgres hands back jsonb and text arrays as text. The pages expect a real object and
    // a real array, so those two column types are converted here, once, for every table.
    private array $types = [];

    private function columnTypes(string $table): array
    {
        if (! isset($this->types[$table])) {
            $this->types[$table] = DB::table('information_schema.columns')
                ->where('table_schema', 'public')
                ->where('table_name', $table)
                ->pluck('udt_name', 'column_name')->all();
        }

        return $this->types[$table];
    }

    private function decode(string $table, array $row): array
    {
        $types = $this->columnTypes($table);
        foreach ($row as $k => $v) {
            $t = $types[$k] ?? '';
            if ($v === null) {
                continue;
            }
            if ($t === 'jsonb' || $t === 'json') {
                $row[$k] = is_string($v) ? json_decode($v, true) : $v;
            } elseif ($t === '_text' && is_string($v)) {
                // {a,b,"c d"} -> ['a','b','c d']
                $inner = trim($v, '{}');
                $row[$k] = $inner === '' ? [] : array_map(
                    fn ($x) => trim($x, '"'),
                    str_getcsv($inner, ',', '"', '\\')
                );
            }
        }

        return $row;
    }

    // The real column list, straight from the database. Also acts as the table whitelist.
    private function columns(string $table): array
    {
        if (! preg_match('/^[a-z_]+$/', $table)) {
            return [];
        }
        // Views count as tables here (listings_ranked, public_partners ...).
        $exists = DB::table('information_schema.tables')
            ->where('table_schema', 'public')   // in Postgres the schema is public, not the database name
            ->where('table_name', $table)
            ->exists();
        if (! $exists) {
            return [];
        }

        return Schema::getColumnListing($table);
    }

    // "id,title,listings(title,city)" -> columns to select plus relations to fetch after.
    private function parseSelect(string $select, array $columns, string $table): array
    {
        if (trim($select) === '*') {
            return ['columns' => $columns, 'relations' => []];
        }

        $cols = [];
        $rels = [];
        foreach ($this->splitTop($select) as $token) {
            if (preg_match('/^([a-z_]+)(!inner)?\((.*)\)$/', $token, $m)) {
                $name = $m[1];
                if (isset($this->relations[$table][$name])) {
                    $rels[$name] = array_merge($this->relations[$table][$name], [
                        'columns' => trim($m[3]) === '*' ? [] : array_map('trim', explode(',', $m[3])),
                    ]);
                }
                continue;
            }
            if (in_array($token, $columns, true)) {
                $cols[] = $token;
            }
        }

        return ['columns' => $cols ?: $columns, 'relations' => $rels];
    }

    private function splitTop(string $s): array
    {
        $out = [];
        $depth = 0;
        $cur = '';
        foreach (str_split($s) as $ch) {
            if ($ch === '(') { $depth++; }
            if ($ch === ')') { $depth--; }
            if ($ch === ',' && $depth === 0) { $out[] = trim($cur); $cur = ''; continue; }
            $cur .= $ch;
        }
        if (trim($cur) !== '') { $out[] = trim($cur); }

        return $out;
    }

    // Fetch the rows a select asked for ("listings(title)") in one extra query.
    private function attachRelations(array $rows, array $rels, $user): array
    {
        foreach ($rels as $name => $rel) {
            $ids = array_values(array_unique(array_filter(array_column($rows, $rel['fk']))));
            if (! $ids) {
                continue;
            }
            $cols = $rel['columns'] ?: ['*'];
            $related = DB::table($rel['table'])->whereIn($rel['owner'], $ids)->get($cols)->keyBy($rel['owner']);
            foreach ($rows as &$row) {
                $row[$name] = isset($related[$row[$rel['fk']]]) ? (array) $related[$row[$rel['fk']]] : null;
            }
            unset($row);
        }

        return $rows;
    }

    // Arrays and objects become JSON text, the way the columns are declared.
    private function encode(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_array($v)) {
                $row[$k] = json_encode($v, JSON_UNESCAPED_UNICODE);
            }
        }

        return $row;
    }
}
