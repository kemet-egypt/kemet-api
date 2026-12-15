<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// File storage for the five buckets the site uses.
//
//   POST   /api/storage/{bucket}/{path}   upload (the body is the file itself)
//   GET    /api/storage/{bucket}/{path}   download
//   DELETE /api/storage/{bucket}/{path}   remove
//
// Public buckets (listing photos, avatars) are served to anyone, because they are shown on
// public pages. Private buckets (partner documents, chat and support attachments) need a
// signed link: ?sig=<hmac>&exp=<timestamp>, produced by POST /api/storage/sign.
class StorageController extends Controller
{
    private const PUBLIC = ['listing-photos', 'avatars'];
    private const BUCKETS = ['listing-photos', 'avatars', 'verification-docs', 'chat-files', 'support-files'];

    public function upload(Request $request, string $bucket, string $path = '')
    {
        abort_unless(in_array($bucket, self::BUCKETS, true), 404, 'Unknown bucket');
        abort_if(! $request->user(), 401, 'Please sign in');
        $path = $this->cleanPath($path);
        abort_if($path === '', 422, 'Missing file path');

        $bytes = $request->getContent();
        abort_if(strlen($bytes) > 8 * 1024 * 1024, 413, 'File is larger than 8 MB');

        DB::table('storage_objects')->updateOrInsert(
            ['bucket' => $bucket, 'path' => $path],
            [
                'id' => (string) Str::uuid(),
                'mime' => $request->header('Content-Type', 'application/octet-stream'),
                'size' => strlen($bytes),
                'owner_id' => $request->user()->id,
                'data' => base64_encode($bytes),
                'created_at' => now(),
            ]
        );

        return response()->json(['bucket' => $bucket, 'path' => $path, 'size' => strlen($bytes)]);
    }

    public function show(Request $request, string $bucket, string $path = '')
    {
        abort_unless(in_array($bucket, self::BUCKETS, true), 404, 'Unknown bucket');
        $path = $this->cleanPath($path);

        if (! in_array($bucket, self::PUBLIC, true) && ! $this->signatureOk($request, $bucket, $path)) {
            abort_unless($request->user(), 401, 'Please sign in');
        }

        $row = DB::table('storage_objects')->where('bucket', $bucket)->where('path', $path)->first();
        abort_if(! $row, 404, 'File not found');

        return response(base64_decode($row->data), 200, [
            'Content-Type' => $row->mime,
            'Cache-Control' => 'public, max-age=86400',
            'Content-Length' => (string) $row->size,
        ]);
    }

    public function destroy(Request $request, string $bucket, string $path = '')
    {
        abort_unless(in_array($bucket, self::BUCKETS, true), 404, 'Unknown bucket');
        abort_if(! $request->user(), 401, 'Please sign in');
        $path = $this->cleanPath($path);

        DB::table('storage_objects')->where('bucket', $bucket)->where('path', $path)
            ->where('owner_id', $request->user()->id)->delete();

        return response()->json(['removed' => true]);
    }

    // A temporary link for a private file: the signature covers bucket, path and expiry.
    public function sign(Request $request)
    {
        $data = $request->validate([
            'bucket' => 'required|string',
            'path' => 'required|string',
            'seconds' => 'nullable|integer|min:60|max:86400',
        ]);
        abort_unless(in_array($data['bucket'], self::BUCKETS, true), 404, 'Unknown bucket');

        $exp = time() + (int) ($data['seconds'] ?? 3600);
        $sig = hash_hmac('sha256', $data['bucket'].'/'.$data['path'].'|'.$exp, config('app.key'));
        $url = url('/api/storage/'.$data['bucket'].'/'.ltrim($data['path'], '/')).'?exp='.$exp.'&sig='.$sig;

        return response()->json(['url' => $url, 'expires_at' => $exp]);
    }

    private function signatureOk(Request $request, string $bucket, string $path): bool
    {
        $exp = (int) $request->query('exp', 0);
        $sig = (string) $request->query('sig', '');
        if ($exp < time() || $sig === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $bucket.'/'.$path.'|'.$exp, config('app.key'));

        return hash_equals($expected, $sig);
    }

    // No "../" and no leading slash: the path is only ever a plain key inside a bucket.
    private function cleanPath(string $path): string
    {
        $path = str_replace(['..', '\\'], '', trim($path));
        $path = ltrim($path, '/');

        return preg_match('#^[A-Za-z0-9._/\-]+$#', $path) ? $path : '';
    }
}
