<?php

use App\Http\Controllers\Api\DbController;
use Illuminate\Support\Facades\Route;

// A tiny check the website uses to know the API is awake.
Route::get('/ping', fn () => ['ok' => true, 'app' => 'Kemet API', 'time' => now()->toIso8601String()]);

// Login and account (added in the next step).
Route::post('/auth/register', [\App\Http\Controllers\Api\AuthController::class, 'register']);
Route::post('/auth/login', [\App\Http\Controllers\Api\AuthController::class, 'login']);
Route::post('/auth/verify-otp', [\App\Http\Controllers\Api\AuthController::class, 'verifyOtp']);
Route::post('/auth/resend-otp', [\App\Http\Controllers\Api\AuthController::class, 'resendOtp']);
Route::post('/auth/logout', [\App\Http\Controllers\Api\AuthController::class, 'logout']);
Route::get('/auth/me', [\App\Http\Controllers\Api\AuthController::class, 'me']);

// The database functions the website calls by name.
Route::post('/rpc/{name}', \App\Http\Controllers\Api\RpcController::class);

// Files: photos, avatars, partner documents, chat attachments.
Route::post('/storage/sign', [\App\Http\Controllers\Api\StorageController::class, 'sign']);
Route::post('/storage/{bucket}/{path?}', [\App\Http\Controllers\Api\StorageController::class, 'upload'])->where('path', '.*');
Route::get('/storage/{bucket}/{path?}', [\App\Http\Controllers\Api\StorageController::class, 'show'])->where('path', '.*');
Route::delete('/storage/{bucket}/{path?}', [\App\Http\Controllers\Api\StorageController::class, 'destroy'])->where('path', '.*');

// Card payments: the guest starts one, Paymob calls the hook when it ends.
Route::post('/pay/paymob', [\App\Http\Controllers\Api\PaymentController::class, 'start']);
Route::post('/pay/paymob/hook', [\App\Http\Controllers\Api\PaymentController::class, 'hook']);

// Data for every table the website uses.
Route::get('/db/{table}', [DbController::class, 'index']);
Route::post('/db/{table}', [DbController::class, 'store']);
Route::patch('/db/{table}', [DbController::class, 'update']);
Route::delete('/db/{table}', [DbController::class, 'destroy']);

// Temporary probe for the invoice-number migration. Removed as soon as it has answered.
Route::get('/_probe', function () {
    $out = [];
    $probes = [
        'sequence' => "SELECT last_value, is_called FROM order_invoice_seq",
        'index' => "SELECT COUNT(*) AS c FROM pg_indexes WHERE indexname = 'orders_invoice_no_key'",
        'migrations' => "SELECT COUNT(*) AS c FROM migrations",
        'dupes' => "SELECT COUNT(*) AS c FROM (SELECT invoice_no FROM orders WHERE invoice_no IS NOT NULL GROUP BY 1 HAVING COUNT(*) > 1) t",
        'orders' => "SELECT COUNT(*) AS c FROM orders",
    ];
    foreach ($probes as $k => $sql) {
        try { $out[$k] = \Illuminate\Support\Facades\DB::selectOne($sql); }
        catch (\Throwable $e) { $out[$k] = 'ERR: '.$e->getMessage(); }
    }

    return response()->json($out);
});
