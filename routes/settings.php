<?php

use App\Http\Controllers\Settings\ContactController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Sprint 24d · email and phone changes, each proven twice.
    Route::post('settings/email', [ContactController::class, 'requestEmail'])->middleware('throttle:5,1')->name('email-change.request');
    Route::post('settings/phone', [ContactController::class, 'requestPhone'])->middleware('throttle:5,1')->name('phone-change.request');
    Route::post('settings/phone/verify', [ContactController::class, 'confirmPhone'])->middleware('throttle:10,1')->name('phone-change.verify');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/appearance');
    })->name('appearance');
});

// The link in the email to the new address works on any device, signed in or not.
Route::get('settings/email/confirm/{token}', [ContactController::class, 'confirmEmail'])->middleware('throttle:10,1')->where('token', '[A-Za-z0-9]{48}')->name('email-change.confirm');
