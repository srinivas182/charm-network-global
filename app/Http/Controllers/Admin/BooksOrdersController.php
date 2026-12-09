<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Commerce\Address;
use App\Domain\Commerce\Fulfilment;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Product;
use App\Domain\Commerce\Subscription;
use App\Jobs\SendOrderToPrinter;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A4 · Books orders and Lulu: every order from payment through tax to printing and
 * delivery, the book's print files, and fixes for print problems.
 */
final class BooksOrdersController
{
    public const FILTERS = ['all', 'autoship', 'one_time', 'join', 'payment_failed', 'print_problem'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? (string) $request->query('filter') : 'all';
        $search = trim((string) $request->query('q', ''));
        $today = now()->startOfDay();

        $orders = Order::query()->with(['member.user:id,name', 'fulfilment'])->where('books_quantity', '>', 0)
            ->when(in_array($filter, ['autoship', 'one_time', 'join'], true), fn ($q) => $q->where('source', $filter))
            ->when($filter === 'payment_failed', fn ($q) => $q->where('status', Order::STATUS_FAILED))
            ->when($filter === 'print_problem', fn ($q) => $q->whereHas('fulfilment', fn ($f) => $f->where('status', Fulfilment::PROBLEM)))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$search}%")->orWhere('member_id', ctype_digit($search) ? (int) $search : -1)))
            ->latest('id')->paginate(25)->withQueryString()
            ->through(fn (Order $o): array => [
                'id' => $o->id,
                'reference' => $o->reference,
                'createdAt' => $o->created_at?->toIso8601String(),
                'member' => $o->member === null ? null : ['id' => $o->member->id, 'name' => $o->member->user->name],
                'source' => $o->source,
                'totalCents' => $o->total_cents,
                'status' => $o->status,
                'taxStatus' => $o->tax_status,
                'print' => $o->fulfilment === null ? null : [
                    'status' => $o->fulfilment->status,
                    'jobId' => $o->fulfilment->lulu_job_id,
                    'tracking' => $o->fulfilment->tracking_url,
                    'problem' => $o->fulfilment->problem,
                ],
                'shipTo' => $o->ship_to,
            ]);

        $product = Product::books();

        return Inertia::render('admin/books-orders', [
            'orders' => $orders,
            'filter' => $filter,
            'search' => $search,
            'stats' => [
                'ordersToday' => Order::query()->where('status', Order::STATUS_PAID)->where('books_quantity', '>', 0)->where('paid_at', '>=', $today)->count(),
                'retrying' => Subscription::query()->where('status', Subscription::PAST_DUE)->count(),
                'printing' => Fulfilment::query()->whereIn('status', [Fulfilment::QUEUED, Fulfilment::CREATED, Fulfilment::IN_PRODUCTION])->count(),
                'problems' => Fulfilment::query()->where('status', Fulfilment::PROBLEM)->count(),
            ],
            'product' => [
                'podPackageId' => $product->lulu_pod_package_id,
                'hasInterior' => $product->interior_path !== null,
                'hasCover' => $product->cover_path !== null,
                'printReady' => $product->isPrintReady(),
            ],
            'canManage' => Gate::allows('integrations.manage'),
        ]);
    }

    public function updateProduct(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pod_package_id' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9]+$/'],
            'interior' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:204800'],
            'cover' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:51200'],
        ], ['pod_package_id.regex' => 'Use the spec code exactly as Lulu shows it (letters and numbers only).']);

        $product = Product::books();
        $changes = [];

        if (isset($data['pod_package_id']) && $data['pod_package_id'] !== $product->lulu_pod_package_id) {
            $changes['lulu_pod_package_id'] = $data['pod_package_id'];
        }

        foreach (['interior', 'cover'] as $kind) {
            if ($request->hasFile($kind)) {
                $changes["{$kind}_path"] = $request->file($kind)?->storeAs('products', "books-{$kind}-".now()->format('YmdHis').'.pdf', 'local');
            }
        }

        if ($changes !== []) {
            $product->forceFill($changes)->save();
            $this->audit->record('product.print_files_changed', $product, null, ['fields' => array_keys($changes)], $this->user($request));
        }

        return back()->with('status', $product->isPrintReady() ? 'Book saved. New print jobs will use these files.' : 'Saved. Add the remaining items so books can be printed.');
    }

    public function resend(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->isPaid() && $order->hasBooks(), 404);
        $fulfilment = Fulfilment::query()->firstOrCreate(['order_id' => $order->id]);

        if ($fulfilment->lulu_job_id !== null && $fulfilment->status !== Fulfilment::PROBLEM) {
            return back()->with('status', 'This order already has a print job at Lulu.');
        }

        // A rejected job at Lulu needs a new job; clear the old id so a fresh one is created.
        $fulfilment->forceFill(['lulu_job_id' => null, 'status' => Fulfilment::QUEUED, 'problem' => null])->save();
        SendOrderToPrinter::dispatch($order->id);
        $this->audit->record('order.resent_to_printer', $order, (string) $request->input('reason', 'Resend to Lulu'), [], $this->user($request));

        return back()->with('status', "Order {$order->reference} sent to Lulu again.");
    }

    public function fixAddress(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(Address::rules() + ['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $address = Address::fromArray($data['ship_to']);
        $before = $order->ship_to;

        $order->forceFill(['ship_to' => $address->toArray()])->save();
        $this->audit->record('order.address_fixed', $order, (string) $data['reason'], ['before' => $before, 'after' => $address->toArray()], $this->user($request));

        return back()->with('status', 'Address updated. Select Resend to Lulu to print with the new address.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
