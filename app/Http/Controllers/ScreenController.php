<?php

declare(strict_types=1);

namespace App\Http\Controllers;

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
        'wallet' => ['route' => 'wallet', 'code' => 'D8', 'title' => 'Wallet & payouts', 'purpose' => 'What you can withdraw now, what is on hold and when it releases, and your Paymenture link.', 'week' => 3],
        'commissions' => ['route' => 'commissions', 'code' => 'D9', 'title' => 'Commission history', 'purpose' => 'Every commission explained: who bought, which level, and the rule that set the amount.', 'week' => 3],
        'retail-log' => ['route' => 'retail-log', 'code' => 'D10', 'title' => 'Retail sales log', 'purpose' => 'Record sales to outside customers and track your monthly retail percentage.', 'week' => 4],
        'kyc-tax' => ['route' => 'kyc-tax', 'code' => 'D11', 'title' => 'KYC & tax forms', 'purpose' => "Upload your driver's licence, sign your W-9 or W-8BEN, and download your 1099-NEC.", 'week' => 4],
        'security' => ['route' => 'security', 'code' => 'D13', 'title' => 'Security & privacy', 'purpose' => 'Sign-in safety, active sessions, message settings and your data requests.', 'week' => 1],
        'support' => ['route' => 'support', 'code' => 'D14', 'title' => 'Support', 'purpose' => 'Quick answers and support tickets linked to your orders.', 'week' => 5],
    ];

    /** @var array<string, array{route: string, capability: string, code: string, title: string, purpose: string, week: int}> */
    public const ADMIN_SCREENS = [
        '' => ['route' => 'overview', 'capability' => 'dashboard.view', 'code' => 'A1', 'title' => 'Overview', 'purpose' => 'Daily health, payouts due in the next 14 days, and the work list.', 'week' => 3],
        'ledger' => ['route' => 'ledger', 'capability' => 'ledger.view', 'code' => 'A6', 'title' => 'Commission ledger', 'purpose' => 'Every credit and reversal with the exact rule that produced it.', 'week' => 3],
        'payouts' => ['route' => 'payouts', 'capability' => 'payouts.manage', 'code' => 'A7', 'title' => 'Escrow & payouts', 'purpose' => 'The 13-day hold, daily releases, Paymenture funding and blocked payouts.', 'week' => 4],
        'refunds' => ['route' => 'refunds', 'capability' => 'orders.refund', 'code' => 'A8', 'title' => 'Refunds & clawbacks', 'purpose' => 'Refunds, chargebacks, 3-day cancellations and negative balances.', 'week' => 4],
        'overrides' => ['route' => 'overrides', 'capability' => 'overrides.set', 'code' => 'A9', 'title' => 'Member overrides', 'purpose' => 'Controlled exceptions to the standard rules, each with a reason.', 'week' => 4],
        'kyc' => ['route' => 'kyc', 'capability' => 'kyc.review', 'code' => 'A11', 'title' => 'KYC & retail logs', 'purpose' => 'Identity review, retail percentages and checkout attestations.', 'week' => 4],
        'tax' => ['route' => 'tax', 'capability' => 'tax.view', 'code' => 'A12', 'title' => 'Tax: Avalara & 1099', 'purpose' => 'Sales tax reports, tax forms and the yearly 1099-NEC export.', 'week' => 5],
        'privacy' => ['route' => 'privacy', 'capability' => 'privacy.manage', 'code' => 'A13', 'title' => 'Privacy requests', 'purpose' => 'CCPA and UK GDPR data exports and deletions.', 'week' => 5],
        'audit-log' => ['route' => 'audit-log', 'capability' => 'audit_log.view', 'code' => 'A16', 'title' => 'Audit log', 'purpose' => 'Permanent record of every admin action and security event.', 'week' => 5],
    ];

    public function member(string $slug): Response
    {
        return Inertia::render('screen-placeholder', ['area' => 'member', 'screen' => self::MEMBER_SCREENS[$slug]]);
    }

    public function admin(string $slug): Response
    {
        $screen = self::ADMIN_SCREENS[$slug];

        return Inertia::render('screen-placeholder', ['area' => 'admin', 'screen' => $screen]);
    }
}
