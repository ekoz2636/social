<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

use App\Http\Controllers\AboutController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DialogsController;
use App\Http\Controllers\ProfileController;

/** Auth routes */
Route::namespace('Auth')->group(function () {
    Route::get('/', [LoginController::class, 'index'])->name('login');
    Route::get('/auth/logout', [LoginController::class, 'logout']);
    Route::post('/auth/authenticate', [LoginController::class, 'authenticate']);
    Route::post('/auth/register', [RegisterController::class, 'register']);
});

/** Profile routes */
Route::middleware(['auth', 'deleted'])->group(function () {
    Route::get('/profile/view', [ProfileController::class, 'index']);
    Route::get('/profile/restore', [ProfileController::class, 'restore']);
    Route::get('/profile/edit', [ProfileController::class, 'edit']);
    Route::get('/profile/settings', [ProfileController::class, 'settings']);
    Route::get('/profile/delete', [ProfileController::class, 'delete']);
});

/** Dialogs routes */
Route::middleware(['auth', 'deleted'])->group(function () {
    Route::get('/dialogs', [DialogsController::class, 'index']);
    Route::get('/dialog', [DialogsController::class, 'view']);
});

/** Static */
Route::get('/about', [AboutController::class, 'index']);
