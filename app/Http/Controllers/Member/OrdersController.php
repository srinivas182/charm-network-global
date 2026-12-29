<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Shopify\MemberOrders;
use App\Domain\Shopify\OrderTracking;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D24 · My orders (Sprint 29g): track every clothing and Books order, package by package.
 */
final class OrdersController
{
    use CurrentMember;

    public function __invoke(Request $request, MemberOrders $orders): Response
    {
        return Inertia::render('orders', [
            ...$orders->for($this->member($request)),
            'labels' => OrderTracking::LABELS,
            'shopUrl' => rtrim((string) config('cng.shop_url'), '/'),
        ]);
    }
}
