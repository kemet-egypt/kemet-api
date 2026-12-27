<?php

use App\Http\Controllers\Api\DbController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

// A tiny check the website uses to know the API is awake.
Route::get('/ping', fn () => ['ok' => true, 'app' => 'Kemet API', 'time' => now()->toIso8601String()]);


// The public "contact us" form. It writes straight into contact_messages, the table the
// admin console reads, so a message sent from the website reaches the console.
Route::post('/contact', function (Request $request) {
    $data = $request->validate([
        'name' => 'required|string|max:120',
        'email' => 'required|email|max:200',
        'message' => 'required|string|max:3000',
    ]);

    DB::table('contact_messages')->insert([
        'id' => (string) Str::uuid(),
        'name' => $data['name'],
        'email' => $data['email'],
        'message' => $data['message'],
        'created_at' => now(),
    ]);

    return response()->json(['ok' => true], 201);
});

// Login and account (added in the next step).
Route::post('/auth/register', [\App\Http\Controllers\Api\AuthController::class, 'register']);
Route::post('/auth/login', [\App\Http\Controllers\Api\AuthController::class, 'login']);
Route::post('/auth/verify-otp', [\App\Http\Controllers\Api\AuthController::class, 'verifyOtp']);
Route::post('/auth/resend-otp', [\App\Http\Controllers\Api\AuthController::class, 'resendOtp']);
Route::post('/auth/logout', [\App\Http\Controllers\Api\AuthController::class, 'logout']);
Route::get('/auth/me', [\App\Http\Controllers\Api\AuthController::class, 'me']);

// The database functions the website calls by name.
// The trip assistant, the chat translator and the voice token. They used to be Supabase edge
// functions; they are our own routes now.
Route::post('/ai/chat', [\App\Http\Controllers\Api\AiController::class, 'chat'])
    ->middleware(\App\Http\Middleware\OptionalSanctum::class);
Route::post('/ai/translate', [\App\Http\Controllers\Api\AiController::class, 'translate'])
    ->middleware(\App\Http\Middleware\OptionalSanctum::class);
Route::post('/ai/voice-token', [\App\Http\Controllers\Api\AiController::class, 'voiceToken']);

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
