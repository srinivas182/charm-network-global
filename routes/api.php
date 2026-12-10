<?php

use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Support\Facades\Route;

/*
| API v1 (Sprint 21). Read-only. Keys are created by CNG staff on A24 · API & webhooks.
| v1 only ever gains fields and endpoints; anything that would break an integration goes in v2.
*/
Route::prefix('v1')->group(function () {
    Route::get('openapi.json', [ApiController::class, 'spec'])->name('api.v1.spec');

    Route::middleware('api.key')->get('me', [ApiController::class, 'me'])->name('api.v1.me');
    Route::middleware('api.key:members.read')->get('members', [ApiController::class, 'members'])->name('api.v1.members');
    Route::middleware('api.key:members.read')->get('members/{id}', [ApiController::class, 'member'])->whereNumber('id')->name('api.v1.member');
    Route::middleware('api.key:orders.read')->get('orders', [ApiController::class, 'orders'])->name('api.v1.orders');
    Route::middleware('api.key:commissions.read')->get('commissions', [ApiController::class, 'commissions'])->name('api.v1.commissions');
    Route::middleware('api.key:cycles.read')->get('cycles', [ApiController::class, 'cycles'])->name('api.v1.cycles');
    Route::middleware('api.key:payouts.read')->get('payouts', [ApiController::class, 'payouts'])->name('api.v1.payouts');
    Route::middleware('api.key:events.read')->get('events', [ApiController::class, 'events'])->name('api.v1.events');
});
