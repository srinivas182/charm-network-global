<?php

declare(strict_types=1);

namespace App\Domain\Alerts;

/**
 * The alerts a member can receive. Every alert appears in the bell (in-app); email, text and
 * phone notifications follow each person's choices. "Required" alerts always email, because
 * members must be told before money is taken or when it fails.
 */
final class AlertType
{
    public const COMMISSION_EARNED = 'commission_earned';

    public const TEAM_JOINED = 'team_joined';

    public const PAYOUT = 'payout';

    public const CYCLE_ENDING = 'cycle_ending';

    public const AUTOSHIP_UPCOMING = 'autoship_upcoming';

    public const AUTOSHIP_CONFIRMED = 'autoship_confirmed';

    public const PAYMENT_DECLINED = 'payment_declined';

    public const BOOK_SHIPPED = 'book_shipped';

    public const CLOTHING_SHIPPED = 'clothing_shipped';

    public const RESTART_REMINDER = 'restart_reminder';

    public const TEAM_NOTE = 'team_note';

    public const SITE_LEAD = 'site_lead';

    public const SITE_REVIEW = 'site_review';

    public const ACADEMY = 'academy';

    public const RECOGNITION = 'recognition';

    public const BROADCAST = 'broadcast';

    public const EVENTS = 'events';

    public const ACCOUNT_REVIEW = 'account_review';

    public const RETAIL_RECEIPT = 'retail_receipt';

    public const SUPPORT_REPLY = 'support_reply';

    /** @var array<string, array{label: string, hint: string, email: bool, sms: bool, push: bool, required: bool}> */
    public const ALL = [
        self::COMMISSION_EARNED => ['label' => 'Commission earned', 'hint' => 'Each time a purchase in your team pays you.', 'email' => false, 'sms' => false, 'push' => true, 'required' => false],
        self::TEAM_JOINED => ['label' => 'Someone joined your team', 'hint' => 'When a person joins with your link.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::PAYOUT => ['label' => 'Payouts', 'hint' => 'When a payout is sent, paid, or comes back.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::CYCLE_ENDING => ['label' => 'Cycle ending without Books', 'hint' => 'Three days before your cycle resets, if you have no Books purchase yet.', 'email' => true, 'sms' => true, 'push' => true, 'required' => false],
        self::SITE_LEAD => ['label' => 'Questions from your website', 'hint' => 'When a visitor asks you a question on your website.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::SITE_REVIEW => ['label' => 'Website review', 'hint' => 'When staff approve your website or ask for changes.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::ACADEMY => ['label' => 'Academy', 'hint' => 'Certificates and new courses.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::RECOGNITION => ['label' => 'Badges', 'hint' => 'When you earn a new badge.', 'email' => false, 'sms' => false, 'push' => true, 'required' => false],
        self::BROADCAST => ['label' => 'Team messages and announcements', 'hint' => 'Messages from your upline leaders and from CNG.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::EVENTS => ['label' => 'Events', 'hint' => 'Reminders for events you signed up for, and changes to them.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::TEAM_NOTE => ['label' => 'Notes from your sponsor', 'hint' => 'Short messages from your upline sent through the platform.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::AUTOSHIP_UPCOMING => ['label' => 'Auto-ship reminder', 'hint' => 'A few days before your card is charged.', 'email' => true, 'sms' => false, 'push' => false, 'required' => true],
        self::AUTOSHIP_CONFIRMED => ['label' => 'Auto-ship confirmation', 'hint' => 'The terms you agreed to when auto-ship starts, to keep.', 'email' => true, 'sms' => false, 'push' => false, 'required' => true],
        self::ACCOUNT_REVIEW => ['label' => 'ID and tax form review', 'hint' => 'When staff approve your ID or tax form, or say what to fix.', 'email' => true, 'sms' => false, 'push' => true, 'required' => true],
        self::PAYMENT_DECLINED => ['label' => 'Payment declined', 'hint' => 'When a card payment fails.', 'email' => true, 'sms' => true, 'push' => true, 'required' => true],
        self::BOOK_SHIPPED => ['label' => 'Book shipped', 'hint' => 'With the tracking link.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::CLOTHING_SHIPPED => ['label' => 'Clothing order shipped', 'hint' => 'When a package of your own clothing order ships and when it is delivered.', 'email' => false, 'sms' => false, 'push' => true, 'required' => false],
        self::RETAIL_RECEIPT => ['label' => 'Honesty Receipt reminders', 'hint' => 'When a month has no retail sale recorded, and urgently before month end.', 'email' => true, 'sms' => false, 'push' => true, 'required' => false],
        self::SUPPORT_REPLY => ['label' => 'Support replies', 'hint' => 'When CNG support answers one of your tickets.', 'email' => true, 'sms' => false, 'push' => true, 'required' => true],
        self::RESTART_REMINDER => ['label' => 'Keep your place (dormant)', 'hint' => 'Reminders before your restart deadline.', 'email' => true, 'sms' => true, 'push' => true, 'required' => true],
    ];
}
