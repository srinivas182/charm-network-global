<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Members\Member;
use App\Domain\Shopify\LateShipments;
use App\Domain\Shopify\OrderTracking;
use App\Domain\Shopify\ShopifyOrder;
use App\Domain\Shopify\ShopifyOrderSync;
use App\Domain\Shopify\ShopifyShipment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * A5 · Shopify clothing orders: what was synced, who was credited and how, and
 * assigning orders that could not be linked to a member. Sprint 29g: packages, tracking and
 * a late-shipments list by supplier.
 */
final class ShopifyOrdersController
{
    public function index(Request $request, IntegrationVault $vault, LateShipments $late): Response
    {
        $filter = in_array($request->query('filter'), ['unlinked', 'late'], true) ? (string) $request->query('filter') : 'all';
        $search = trim((string) $request->query('q', ''));
        $today = now()->startOfDay();

        $orders = ($filter === 'late' ? $late->query() : ShopifyOrder::query())
            ->with(['credited.user:id,name', 'buyer.user:id,name', 'cycle:id,cp_rank,clothing_cents', 'shipments'])
            ->when($filter === 'unlinked', fn ($q) => $q->whereNull('credited_member_id'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->latest('ordered_at')->paginate(25)->withQueryString()
            ->through(fn (ShopifyOrder $o): array => [
                'id' => $o->id,
                'name' => $o->name,
                'orderedAt' => $o->ordered_at->toIso8601String(),
                'email' => $o->email,
                'buyer' => $o->buyer === null ? null : ['id' => $o->buyer->id, 'name' => $o->buyer->user->name],
                'credited' => $o->credited === null ? null : ['id' => $o->credited->id, 'name' => $o->credited->user->name],
                'attribution' => $o->attribution,
                'ref' => $o->ref,
                'volumeCents' => $o->volume_cents,
                'status' => $o->status,
                'rankAfter' => $o->cycle?->cp_rank,
                'excludedCents' => $o->excluded_cents,
                'vendors' => $o->vendors ?? [],
                'tracking' => $o->trackingState(),
                'packages' => $o->shipments->map(fn (ShopifyShipment $s): array => [
                    'id' => $s->id,
                    'state' => $s->state(),
                    'shipper' => $s->shipper(),
                    'carrier' => $s->carrier,
                    'trackingNumber' => $s->tracking_number,
                    'trackingUrl' => $s->tracking_url,
                    'shippedAt' => $s->shipped_at?->toIso8601String(),
                ])->values()->all(),
            ]);

        return Inertia::render('admin/shopify-orders', [
            'orders' => $orders,
            'filter' => $filter,
            'search' => $search,
            'connected' => $vault->config(Provider::Shopify) !== null,
            'late' => [...$late->summary(), 'days' => $late->days()],
            'labels' => OrderTracking::LABELS,
            'stats' => [
                'syncedToday' => ShopifyOrder::query()->where('created_at', '>=', $today)->count(),
                'volumeTodayCents' => (int) ShopifyOrder::query()->where('status', ShopifyOrder::PAID)->where('ordered_at', '>=', $today)->sum('volume_cents'),
                'unlinked' => ShopifyOrder::query()->whereNull('credited_member_id')->where('status', ShopifyOrder::PAID)->count(),
                'lastReconciliation' => Cache::get('shopify.last_reconciliation'),
            ],
        ]);
    }

    public function assign(Request $request, ShopifyOrder $order, ShopifyOrderSync $sync): RedirectResponse
    {
        $data = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $sync->assign($order, Member::query()->findOrFail((int) $data['member_id']), (string) $data['reason'], $user);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['member_id' => $e->getMessage()]);
        }

        return back()->with('status', "Order {$order->name} credited to member {$data['member_id']}.");
    }
}
