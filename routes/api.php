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

use App\Http\Controllers\Api\DialogsController;
use App\Http\Controllers\Api\MessagesController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Http\Response;

/** Sets the XSRF-TOKEN cookie, its value must be sent back in the X-XSRF-TOKEN header */
Route::get('csrf-cookie', fn(): Response => response()->noContent());

Route::middleware(['auth', 'deleted'])->group(function () {
    /** Profile routes */
    Route::post('profile/edit/save', [ProfileController::class, 'editSave']);
    Route::post('profile/settings/save', [ProfileController::class, 'settingsSave']);
    Route::post('profile/settings/change-password', [ProfileController::class, 'changePassword']);

    /** Dialogs routes */
    Route::get('dialogs/chunk', [DialogsController::class, 'chunk']);

    Route::post('dialogs/delete', [DialogsController::class, 'delete']);
    Route::post('dialogs/restore', [DialogsController::class, 'restore']);

    /** Messages routes */
    Route::get('messages/search', [MessagesController::class, 'search']);
    Route::get('messages/chunk', [MessagesController::class, 'chunk']);

    Route::post('messages/delete', [MessagesController::class, 'delete']);
    Route::post('messages/send', [MessagesController::class, 'send']);
});
