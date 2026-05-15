<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TranslationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::prefix('translations')->group(function (): void {
        Route::get('/search', [TranslationController::class, 'search']);
        Route::get('/export/json', [TranslationController::class, 'exportJson']);
    });

    Route::apiResource('translations', TranslationController::class)->only([
        'index',
        'store',
        'show',
        'update',
    ]);
});
