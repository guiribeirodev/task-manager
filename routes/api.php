<?php

use App\Http\Controllers\GeneralController;
use App\Http\Controllers\HabitController;
use App\Http\Controllers\TodoController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => ['message' => 'Olá Mundo!']);
Route::get('/exercicio-html', fn () => '<html><head><title>Nosso olá mundo!</title></head><body><h1> Olá Mundo </h1></body></html>');
Route::post('/messages', [GeneralController::class, 'message']);
Route::get('/openapi.json', fn () => response()->file(resource_path('docs/openapi.json'), ['Content-Type' => 'application/json']));
Route::get('/docs', fn () => response()->file(resource_path('docs/swagger.html')));
Route::get('/redoc', fn () => response()->file(resource_path('docs/redoc.html')));

Route::prefix('users')->controller(UserController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::get('/{id}', 'show')->middleware(App\Http\ValidateId::class);
});

Route::middleware('bot')->group(function () {
    Route::prefix('todos')->controller(TodoController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('/schedule', 'schedule');
        Route::patch('/{id}', 'update')->middleware(App\Http\ValidateId::class);
        Route::delete('/{id}', 'destroy')->middleware(App\Http\ValidateId::class);
    });

    Route::prefix('habits')->controller(HabitController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('/daily', 'daily');
        Route::get('/{id}', 'show')->middleware(App\Http\ValidateId::class);
        Route::patch('/{id}', 'update')->middleware(App\Http\ValidateId::class);
        Route::delete('/{id}', 'destroy')->middleware(App\Http\ValidateId::class);
        Route::post('/{id}/checkin', 'checkin')->middleware(App\Http\ValidateId::class);
        Route::get('/{id}/stats', 'stats')->middleware(App\Http\ValidateId::class);
        Route::get('/{id}/logs', 'logs')->middleware(App\Http\ValidateId::class);
    });
});
