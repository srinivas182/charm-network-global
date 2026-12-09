<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\ScreenController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('welcome'))->name('home');

// Load balancer and uptime monitoring.
Route::get('health', HealthController::class)->name('health');

// Member (distributor) back office — screens D3 to D14.
Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', fn () => Inertia::render('dashboard'))->name('dashboard');

    foreach (ScreenController::MEMBER_SCREENS as $slug => $screen) {
        Route::get($slug, [ScreenController::class, 'member'])->name('member.'.$screen['route'])->defaults('slug', $slug);
    }
});

// Super Admin back office — screens A1 to A16.
Route::middleware(['auth', 'can:access-admin'])->prefix('admin')->name('admin.')->group(function () {
    foreach (ScreenController::ADMIN_SCREENS as $slug => $screen) {
        Route::get($slug, [ScreenController::class, 'admin'])->name($screen['route'])->defaults('slug', $slug);
    }
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
