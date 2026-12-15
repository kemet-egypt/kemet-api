<?php

use App\Http\Controllers\Api\DbController;
use Illuminate\Support\Facades\Route;

// A tiny check the website uses to know the API is awake.
Route::get('/ping', fn () => ['ok' => true, 'app' => 'Kemet API', 'time' => now()->toIso8601String()]);

// Diagnostic while deploying: reports the exact error for each kind of query. Removed once live.
Route::get('/selftest', \App\Http\Controllers\Api\SelfTestController::class);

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

// Data for every table the website uses.
Route::get('/db/{table}', [DbController::class, 'index']);
Route::post('/db/{table}', [DbController::class, 'store']);
Route::patch('/db/{table}', [DbController::class, 'update']);
Route::delete('/db/{table}', [DbController::class, 'destroy']);
