<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\CompPlan\CompPlanVersion;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sprint 0: every screen from the user-journey documents has its route,
 * navigation entry and a placeholder page saying which week it lands in.
 * Screens are replaced by real controllers as each sprint delivers them.
 */
final class ScreenController
{
    /** @var array<string, array{route: string, code: string, title: string, purpose: string, week: int}> */
    public const MEMBER_SCREENS = [
        'team' => ['route' => 'team', 'code' => 'D5', 'title' => 'My team', 'purpose' => 'Your downline five levels deep, who is active, and who needs help before their restart deadline.', 'week' => 2],
        'books' => ['route' => 'books', 'code' => 'D6', 'title' => 'Books & auto-ship', 'purpose' => 'Manage your monthly Books auto-ship, buy a one-time package, and track every book to your door.', 'week' => 2],
        'shop' => ['route' => 'shop', 'code' => 'D7', 'title' => 'Shop clothing', 'purpose' => 'Your clothing qualification and rank, plus links to shop and share billyisaac.shop.', 'week' => 2],
        'wallet' => ['route' => 'wallet', 'code' => 'D8', 'title' => 'Wallet & payouts', 'purpose' => 'What you can withdraw now, what is on hold and when it releases, and your Paymenture link.', 'week' => 3],
        'commissions' => ['route' => 'commissions', 'code' => 'D9', 'title' => 'Commission history', 'purpose' => 'Every commission explained: who bought, which level, and the rule that set the amount.', 'week' => 3],
        'retail-log' => ['route' => 'retail-log', 'code' => 'D10', 'title' => 'Retail sales log', 'purpose' => 'Record sales to outside customers and track your monthly retail percentage.', 'week' => 4],
        'kyc-tax' => ['route' => 'kyc-tax', 'code' => 'D11', 'title' => 'KYC & tax forms', 'purpose' => "Upload your driver's licence, sign your W-9 or W-8BEN, and download your 1099-NEC.", 'week' => 4],
        'annual-fee' => ['route' => 'annual-fee', 'code' => 'D12', 'title' => 'Annual fee', 'purpose' => 'Your membership plan, what has been paid, and when it renews.', 'week' => 2],
        'security' => ['route' => 'security', 'code' => 'D13', 'title' => 'Security & privacy', 'purpose' => 'Sign-in safety, active sessions, message settings and your data requests.', 'week' => 1],
        'support' => ['route' => 'support', 'code' => 'D14', 'title' => 'Support', 'purpose' => 'Quick answers and support tickets linked to your orders.', 'week' => 5],
    ];

    /** @var array<string, array{route: string, code: string, title: string, purpose: string, week: int}> */
    public const ADMIN_SCREENS = [
        '' => ['route' => 'overview', 'code' => 'A1', 'title' => 'Overview', 'purpose' => 'Daily health, payouts due in the next 14 days, and the work list.', 'week' => 3],
        'members' => ['route' => 'members', 'code' => 'A2', 'title' => 'Members', 'purpose' => 'Find any member, see their full status and take support actions.', 'week' => 1],
        'genealogy' => ['route' => 'genealogy', 'code' => 'A3', 'title' => 'Genealogy', 'purpose' => "Any member's tree and upline, the forfeit queue, and member moves.", 'week' => 1],
        'books-orders' => ['route' => 'books-orders', 'code' => 'A4', 'title' => 'Books orders & Lulu', 'purpose' => 'Every Books order from payment through tax to printing and delivery.', 'week' => 2],
        'shopify-orders' => ['route' => 'shopify-orders', 'code' => 'A5', 'title' => 'Shopify clothing orders', 'purpose' => 'Orders synced from billyisaac.shop, who was credited, and unlinked orders.', 'week' => 2],
        'ledger' => ['route' => 'ledger', 'code' => 'A6', 'title' => 'Commission ledger', 'purpose' => 'Every credit and reversal with the exact rule that produced it.', 'week' => 3],
        'payouts' => ['route' => 'payouts', 'code' => 'A7', 'title' => 'Escrow & payouts', 'purpose' => 'The 13-day hold, daily releases, Paymenture funding and blocked payouts.', 'week' => 4],
        'refunds' => ['route' => 'refunds', 'code' => 'A8', 'title' => 'Refunds & clawbacks', 'purpose' => 'Refunds, chargebacks, 3-day cancellations and negative balances.', 'week' => 4],
        'overrides' => ['route' => 'overrides', 'code' => 'A9', 'title' => 'Member overrides', 'purpose' => 'Controlled exceptions to the standard rules, each with a reason.', 'week' => 4],
        'comp-plan' => ['route' => 'comp-plan', 'code' => 'A10', 'title' => 'Comp plan settings', 'purpose' => 'The versioned compensation plan the engine reads.', 'week' => 0],
        'kyc' => ['route' => 'kyc', 'code' => 'A11', 'title' => 'KYC & retail logs', 'purpose' => 'Identity review, retail percentages and checkout attestations.', 'week' => 4],
        'tax' => ['route' => 'tax', 'code' => 'A12', 'title' => 'Tax: Avalara & 1099', 'purpose' => 'Sales tax reports, tax forms and the yearly 1099-NEC export.', 'week' => 5],
        'privacy' => ['route' => 'privacy', 'code' => 'A13', 'title' => 'Privacy requests', 'purpose' => 'CCPA and UK GDPR data exports and deletions.', 'week' => 5],
        'staff' => ['route' => 'staff', 'code' => 'A14', 'title' => 'Staff roles', 'purpose' => 'Per-capability permissions and staff accounts.', 'week' => 1],
        'integrations' => ['route' => 'integrations', 'code' => 'A15', 'title' => 'Integrations health', 'purpose' => 'Connections, recent events, retries and reconciliation.', 'week' => 5],
        'audit-log' => ['route' => 'audit-log', 'code' => 'A16', 'title' => 'Audit log', 'purpose' => 'Permanent record of every admin action and security event.', 'week' => 5],
    ];

    public function member(string $slug): Response
    {
        return Inertia::render('screen-placeholder', ['area' => 'member', 'screen' => self::MEMBER_SCREENS[$slug]]);
    }

    public function admin(string $slug): Response
    {
        $screen = self::ADMIN_SCREENS[$slug];

        if ($slug === 'comp-plan') {
            return Inertia::render('admin/comp-plan', [
                'screen' => $screen,
                'versions' => CompPlanVersion::query()
                    ->orderByDesc('effective_at')
                    ->get(['id', 'version', 'status', 'effective_at', 'activated_at', 'notes', 'settings']),
            ]);
        }

        return Inertia::render('screen-placeholder', ['area' => 'admin', 'screen' => $screen]);
    }
}
