<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

/** Staff reviewed the member's ID check or tax form (D11): the decision and, if rejected, what to fix. */
final class ComplianceReviewed extends AlertNotification
{
    public function __construct(public readonly string $what, public readonly bool $approved, public readonly string $note) {}

    public function type(): string
    {
        return AlertType::ACCOUNT_REVIEW;
    }

    public function title(): string
    {
        $what = $this->what === 'kyc' ? __('ID check') : __('tax form');

        return $this->approved ? __('Your :what was approved', ['what' => $what]) : __('Your :what needs a change', ['what' => $what]);
    }

    public function body(): string
    {
        return $this->approved
            ? __('Thank you. Nothing else is needed.')
            : __('Reason from staff: :note. Open KYC & tax forms to send it again.', ['note' => $this->note]);
    }

    public function url(): string
    {
        return route('kyc-tax');
    }
}
