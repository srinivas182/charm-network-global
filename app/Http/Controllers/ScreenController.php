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
        'security' => ['route' => 'security', 'code' => 'D13', 'title' => 'Security & privacy', 'purpose' => 'Sign-in safety, active sessions, message settings and your data requests.', 'week' => 1],
        'support' => ['route' => 'support', 'code' => 'D14', 'title' => 'Support', 'purpose' => 'Quick answers and support tickets linked to your orders.', 'week' => 5],
    ];

    /** @var array<string, array{route: string, capability: string, code: string, title: string, purpose: string, week: int}> */
    public const ADMIN_SCREENS = [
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
