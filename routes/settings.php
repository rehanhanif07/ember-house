<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

// Password, two-factor sign-in and deleting the account live in Account → Profile and settings.

Route::middleware(['auth'])->group(function () {
    // Old addresses from the starter kit, so bookmarks and old emails still land somewhere useful.
    foreach (['dashboard', 'settings', 'settings/profile', 'settings/security', 'settings/appearance'] as $old) {
        Route::get($old, fn () => redirect('/account?tab=profile'));
    }
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('account/delete', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::put('account/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1,password')
        ->name('user-password.update');

    // Two-factor changes need the password typed again; this asks for it, then goes back.
    Route::get('account/security', [SecurityController::class, 'unlock'])
        ->middleware(RequirePassword::class)
        ->name('account.security');
});
