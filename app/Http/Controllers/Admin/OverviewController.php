<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Commerce\Fulfilment;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Subscription;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Dashboard\AdminDashboardStats;
use App\Domain\Members\Member;
use App\Domain\Risk\RiskCase;
use App\Domain\Shopify\ShopifyOrder;
use App\Domain\Support\SupportTicket;
use App\Support\Audit\AuditLog;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A1 · Overview: the business today — members, sales, commissions, money owed to members,
 * the next releases, and anything that needs attention.
 */
final class OverviewController
{
    public function __invoke(Request $request, PlatformClock $clock, AdminDashboardStats $stats): Response
    {
        $now = CarbonImmutable::now();
        $todayStart = $clock->local($now)->startOfDay()->utc();
        $weekStart = $todayStart->subDays(6);

        $released = (int) CommissionEntry::query()->where('release_at', '<=', $now)->sum('net_cents');
        $held = (int) CommissionEntry::query()->where('release_at', '>', $now)->sum('net_cents');

        $negative = DB::query()->fromSub(
            DB::table('commission_entries')->select('member_id')->where('release_at', '<=', $now)->groupBy('member_id')->havingRaw('SUM(net_cents) < 0'),
            'negative',
        )->count();

        $releases = CommissionEntry::query()->where('release_at', '>', $now)->where('release_at', '<=', $now->addDays(7))
            ->get(['release_at', 'net_cents'])
            ->groupBy(fn (CommissionEntry $e): string => $clock->local($e->release_at)->toDateString())
            ->map(fn ($rows, string $day): array => ['day' => $day, 'cents' => (int) $rows->sum('net_cents')])
            ->sortKeys()->values()->all();

        $paidBooks = Order::query()->where('status', Order::STATUS_PAID)->where('books_quantity', '>', 0);

        return Inertia::render('admin/overview', [
            // Sprint 27 · charts and KPIs for the chosen range (today, 7d, 30d, 90d, 12m).
            'stats' => $stats->for((string) $request->query('range', AdminDashboardStats::DEFAULT_RANGE)),
            'members' => DB::table('members')->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n): int => (int) $n),
            'joins' => [
                'today' => Member::query()->where('joined_at', '>=', $todayStart)->count(),
                'week' => Member::query()->where('joined_at', '>=', $weekStart)->count(),
            ],
            'sales' => [
                'booksToday' => (clone $paidBooks)->where('paid_at', '>=', $todayStart)->count(),
                'booksTodayCents' => (int) (clone $paidBooks)->where('paid_at', '>=', $todayStart)->sum('subtotal_cents'),
                'booksWeek' => (clone $paidBooks)->where('paid_at', '>=', $weekStart)->count(),
                'clothingTodayCents' => (int) ShopifyOrder::query()->where('status', ShopifyOrder::PAID)->where('ordered_at', '>=', $todayStart)->sum('volume_cents'),
                'clothingWeekCents' => (int) ShopifyOrder::query()->where('status', ShopifyOrder::PAID)->where('ordered_at', '>=', $weekStart)->sum('volume_cents'),
            ],
            'commissions' => [
                'todayCents' => (int) CommissionEntry::query()->whereIn('kind', ['books', 'clothing', 'reversal'])->where('earned_at', '>=', $todayStart)->sum('net_cents'),
                'weekCents' => (int) CommissionEntry::query()->whereIn('kind', ['books', 'clothing', 'reversal'])->where('earned_at', '>=', $weekStart)->sum('net_cents'),
                'deflationSavedWeekCents' => (int) CommissionEntry::query()->whereIn('kind', ['books', 'clothing'])->where('earned_at', '>=', $weekStart)->sum(DB::raw('gross_cents - net_cents')),
                'heldCents' => $held,
                'availableCents' => $released,
                'negativeBalances' => $negative,
            ],
            'releases' => $releases,
            'attention' => [
                'autoshipRetrying' => Subscription::query()->where('status', Subscription::PAST_DUE)->count(),
                'printProblems' => Fulfilment::query()->where('status', Fulfilment::PROBLEM)->count(),
                'taxFailed' => Order::query()->where('tax_status', 'failed')->count(),
                'unlinkedClothing' => ShopifyOrder::query()->whereNull('credited_member_id')->where('status', ShopifyOrder::PAID)->count(),
                'failedJobs' => DB::table('failed_jobs')->count(),
                'supportWaiting' => SupportTicket::query()->where('waiting_on_staff', true)->whereIn('status', SupportTicket::OPEN)->count(),
                'riskCases' => RiskCase::query()->where('status', RiskCase::OPEN)->count(),
                'restartDeadlinesThisWeek' => Member::query()->where('status', Member::STATUS_DORMANT)->where('restart_deadline', '<=', $clock->today()->addDays(7)->toDateString())->count(),
            ],
            'activity' => AuditLog::query()->latest('id')->limit(8)->get(['id', 'action', 'reason', 'created_at'])
                ->map(fn (AuditLog $a): array => ['id' => $a->id, 'action' => $a->action, 'reason' => $a->reason, 'at' => $a->created_at->toIso8601String()])->all(),
        ]);
    }
}
