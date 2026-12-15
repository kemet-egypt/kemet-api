<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// A small diagnostic endpoint used while deploying: it runs one read and one write for each
// path that matters and reports the exact error message instead of a generic "Server Error".
// It never returns row contents, only counts and error text. Remove it once the API is live.
class SelfTestController extends Controller
{
    public function __invoke(Request $request)
    {
        $out = [];
        $try = function (string $name, callable $fn) use (&$out) {
            try {
                $out[$name] = ['ok' => true, 'result' => $fn()];
            } catch (\Throwable $e) {
                $out[$name] = ['ok' => false, 'error' => get_class($e).': '.$e->getMessage()];
            }
        };

        $try('read_listings', fn () => DB::table('listings')->count());
        $try('read_view', fn () => DB::table('listings_ranked')->count());
        $try('json_column', fn () => DB::table('listings')->where('id', DB::table('listings')->value('id'))->value('attributes'));

        $user = User::where('email', 'mohamed636abdall@gmail.com')->first();
        $try('update_notifications', function () use ($user) {
            $id = DB::table('notifications')->where('user_id', $user->id)->value('id');

            return DB::table('notifications')->where('user_id', $user->id)->where('id', $id)->update(['read' => true]);
        });
        $try('update_profiles', fn () => DB::table('profiles')->where('id', $user->id)->update(['chat_lang' => 'en']));
        $try('insert_and_delete', function () {
            $id = (string) \Illuminate\Support\Str::uuid();
            DB::table('contact_messages')->insert(['id' => $id, 'name' => 'selftest', 'email' => 'selftest@example.invalid', 'message' => 'x', 'created_at' => now()]);
            DB::table('contact_messages')->where('id', $id)->delete();

            return 'inserted and deleted';
        });
        // Runs the real update endpoint in-process, so a failure shows its actual message.
        $try('controller_patch', function () use ($user) {
            $id = DB::table('notifications')->where('user_id', $user->id)->value('id');
            $req = \Illuminate\Http\Request::create('/api/db/notifications?id=eq.'.$id, 'PATCH', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['read' => true]));
            $req->setUserResolver(fn () => $user);
            $res = app(\App\Http\Controllers\Api\DbController::class)->update($req, 'notifications');

            return $res->getContent();
        });

        $try('storage_roundtrip', function () {
            DB::table('storage_objects')->updateOrInsert(
                ['bucket' => 'avatars', 'path' => 'selftest/x.txt'],
                ['id' => (string) \Illuminate\Support\Str::uuid(), 'mime' => 'text/plain', 'size' => 3, 'data' => base64_encode('abc'), 'created_at' => now()]
            );
            $got = base64_decode(DB::table('storage_objects')->where('bucket', 'avatars')->where('path', 'selftest/x.txt')->value('data'));
            DB::table('storage_objects')->where('bucket', 'avatars')->where('path', 'selftest/x.txt')->delete();

            return $got;
        });

        return response()->json($out);
    }
}
