<?php

use App\Domain\Members\UsernamePolicy;
use App\Http\Controllers\Admin\GenealogyController;
use App\Http\Controllers\Admin\MembersController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Join\JoinController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Member\TeamController;
use App\Http\Controllers\ScreenController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// D0 · Public landing page (sponsor from a remembered link, otherwise root 3333).
Route::get('/', [LandingController::class, 'home'])->name('home');

// Load balancer and uptime monitoring.
Route::get('health', HealthController::class)->name('health');

// D1 · Join (steps 1–3; Books and payment arrive in Week 2).
Route::middleware(['guest', 'throttle:30,1'])->prefix('join')->name('join')->group(function () {
    Route::get('/', [JoinController::class, 'account']);
    Route::post('/', [JoinController::class, 'storeAccount'])->name('.account');
    Route::get('phone', [JoinController::class, 'phone'])->name('.phone');
    Route::post('phone/send', [JoinController::class, 'sendPhoneCode'])->name('.phone.send');
    Route::post('phone/verify', [JoinController::class, 'verifyPhone'])->name('.phone.verify');
    Route::get('plan', [JoinController::class, 'plan'])->name('.plan');
    Route::post('plan', [JoinController::class, 'storePlan'])->name('.plan.store');
    Route::get('resume/{token}', [JoinController::class, 'resume'])->name('.resume');
});
Route::get('join/done', [JoinController::class, 'done'])->middleware('auth')->name('join.done');

// Member (distributor) back office — screens D3 to D14.
Route::middleware(['auth', 'member'])->group(function () {
    Route::get('dashboard', fn () => Inertia::render('dashboard'))->name('dashboard');

    Route::get('team', [TeamController::class, 'index'])->name('member.team');
    Route::get('team/search', [TeamController::class, 'search'])->name('member.team.search');
    Route::get('team/{member}/children', [TeamController::class, 'children'])->whereNumber('member')->name('member.team.children');
    Route::get('team/{member}', [TeamController::class, 'show'])->whereNumber('member')->name('member.team.show');

    foreach (ScreenController::MEMBER_SCREENS as $slug => $screen) {
        Route::get($slug, [ScreenController::class, 'member'])->name('member.'.$screen['route'])->defaults('slug', $slug);
    }
});

// Super Admin back office — screens A1 to A16. Every screen checks its own capability.
Route::middleware(['auth', 'can:access-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('can:members.view')->group(function () {
        Route::get('members', [MembersController::class, 'index'])->name('members');
        Route::get('genealogy', [GenealogyController::class, 'show'])->name('genealogy');
        Route::get('genealogy/{member}/children', [GenealogyController::class, 'children'])->whereNumber('member')->name('genealogy.children');
    });

    Route::middleware(['can:members.move', 'throttle:20,1'])->prefix('genealogy/move')->name('genealogy.move')->group(function () {
        Route::post('preview', [GenealogyController::class, 'preview'])->name('.preview');
        Route::post('code', [GenealogyController::class, 'sendCode'])->name('.code');
        Route::post('/', [GenealogyController::class, 'move']);
    });

    Route::middleware('can:staff.manage')->prefix('staff')->name('staff')->group(function () {
        Route::get('/', [StaffController::class, 'index']);
        Route::post('roles', [StaffController::class, 'storeRole'])->name('.roles.store');
        Route::put('roles/{role}', [StaffController::class, 'updateRole'])->name('.roles.update');
        Route::post('invite', [StaffController::class, 'invite'])->name('.invite');
        Route::patch('{user}', [StaffController::class, 'updateStaff'])->name('.update');
    });

    foreach (ScreenController::ADMIN_SCREENS as $slug => $screen) {
        Route::get($slug, [ScreenController::class, 'admin'])->middleware('can:'.$screen['capability'])->name($screen['route'])->defaults('slug', $slug);
    }
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// D0 · Personal sponsor links: /3417 or /jane. Registered LAST so real pages always win.
Route::get('{ref}', [LandingController::class, 'sponsor'])
    ->where('ref', '[0-9]{1,10}|'.trim(UsernamePolicy::PATTERN, '/^$'))
    ->name('sponsor-link');
