<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DialogsController;
use App\Http\Controllers\Api\MessagesController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Http\Response;

/** Sets the XSRF-TOKEN cookie, its value must be sent back in the X-XSRF-TOKEN header */
Route::get('csrf-cookie', fn(): Response => response()->noContent());

/** Auth routes */
Route::middleware('throttle:auth')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/register', [AuthController::class, 'register']);
});

/** Available to users with a deleted profile too */
Route::middleware('auth')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
    Route::post('profile/restore', [ProfileController::class, 'restore']);
});

Route::middleware(['auth', 'deleted'])->group(function () {
    /** Profile routes */
    // the length limit keeps the id within bigint
    Route::get('profiles/{id}', [ProfileController::class, 'show'])->where('id', '[0-9]{1,18}');
    Route::post('profile/delete', [ProfileController::class, 'delete']);
    Route::post('profile/edit/save', [ProfileController::class, 'editSave']);
    Route::post('profile/settings/save', [ProfileController::class, 'settingsSave']);
    Route::post('profile/settings/change-password', [ProfileController::class, 'changePassword']);

    /** Dialogs routes */
    Route::get('dialogs/chunk', [DialogsController::class, 'chunk']);
    Route::get('dialogs/{id}', [DialogsController::class, 'show'])->where('id', '[0-9]{1,18}');

    Route::post('dialogs/delete', [DialogsController::class, 'delete']);
    Route::post('dialogs/restore', [DialogsController::class, 'restore']);

    /** Messages routes */
    Route::get('messages/search', [MessagesController::class, 'search']);
    Route::get('messages/chunk', [MessagesController::class, 'chunk']);

    Route::post('messages/delete', [MessagesController::class, 'delete']);
    Route::post('messages/send', [MessagesController::class, 'send']);
});
