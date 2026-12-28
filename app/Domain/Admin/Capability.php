<?php

declare(strict_types=1);

namespace App\Domain\Admin;

/**
 * Everything a staff member can be allowed to do in the Super Admin back office (A14).
 * Each capability is also a Laravel gate with the same name.
 */
enum Capability: string
{
    case ViewDashboard = 'dashboard.view';
    case ViewMembers = 'members.view';
    case EditMemberContact = 'members.edit_contact';
    case MoveMembers = 'members.move';
    case ViewOrders = 'orders.view';
    case RefundOrders = 'orders.refund';
    case ViewLedger = 'ledger.view';
    case ManagePayouts = 'payouts.manage';
    case SetOverrides = 'overrides.set';
    case ViewCompPlan = 'comp_plan.view';
    case ChangeCompPlan = 'comp_plan.change';
    case ReviewKyc = 'kyc.review';
    case ViewTax = 'tax.view';
    case ExportTax = 'tax.export';
    case ManagePrivacy = 'privacy.manage';
    case ManageStaff = 'staff.manage';
    case ViewIntegrations = 'integrations.view';
    case ManageIntegrations = 'integrations.manage';
    case ViewAuditLog = 'audit_log.view';
    case ReviewRisk = 'risk.review';
    case ManageDisclosure = 'income_disclosure.manage';
    case ReviewSites = 'sites.review';
    case ManageAcademy = 'academy.manage';
    case ManageRecognition = 'recognition.manage';
    case ManageComms = 'comms.manage';
    case ManageHelp = 'help.manage';
    case ManageApi = 'api.manage';
    case ManageMarkets = 'markets.manage';
    case ManageWebsite = 'website.manage';
    case AnswerSupport = 'support.answer';

    public function label(): string
    {
        return match ($this) {
            self::ViewDashboard => 'View overview and reports',
            self::ViewMembers => 'View members and genealogy',
            self::EditMemberContact => 'Edit member contact details',
            self::MoveMembers => 'Move members in the tree',
            self::ViewOrders => 'View Books and Shopify orders',
            self::RefundOrders => 'Refund orders',
            self::ViewLedger => 'View the commission ledger',
            self::ManagePayouts => 'Fund and send payouts (Paymenture or PayQuicker)',
            self::SetOverrides => 'Set member overrides',
            self::ViewCompPlan => 'View comp plan settings',
            self::ChangeCompPlan => 'Change comp plan settings',
            self::ReviewKyc => 'Approve or reject KYC',
            self::ViewTax => 'View tax reports and 1099s',
            self::ExportTax => 'Export full tax numbers for the 1099-NEC',
            self::ManagePrivacy => 'Handle privacy requests',
            self::ManageStaff => 'Manage staff and roles',
            self::ViewIntegrations => 'View integrations health',
            self::ManageIntegrations => 'Enter integration keys and go live',
            self::ViewAuditLog => 'View the audit log',
            self::ReviewRisk => 'Review fraud and abuse cases and payout holds',
            self::ManageDisclosure => 'Build and publish the Income Disclosure Statement',
            self::ReviewSites => 'Review and unpublish member websites',
            self::ManageAcademy => 'Write and publish Academy courses',
            self::ManageRecognition => 'Recognition settings and the company wall',
            self::ManageComms => 'Announcements, broadcast, and event review',
            self::ManageHelp => 'Help center articles and assistant questions',
            self::ManageApi => 'API keys and webhooks (CNG\'s own tools)',
            self::ManageMarkets => 'Countries: open, close, and set up markets',
            self::ManageWebsite => 'Edit the public website, blog, and pictures',
            self::AnswerSupport => 'Read and answer member support tickets',
        };
    }

    /** Capabilities only the Owner may ever hold. */
    public function isOwnerOnly(): bool
    {
        return in_array($this, [self::MoveMembers, self::SetOverrides, self::ChangeCompPlan, self::ManageStaff], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c): string => $c->value, self::cases());
    }
}
