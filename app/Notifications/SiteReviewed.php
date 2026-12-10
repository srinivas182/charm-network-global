<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

final class SiteReviewed extends AlertNotification
{
    public function __construct(public readonly bool $approved, public readonly string $note, public readonly bool $unpublished = false) {}

    public function type(): string
    {
        return AlertType::SITE_REVIEW;
    }

    public function title(): string
    {
        return match (true) {
            $this->approved => __('Your website is live'),
            $this->unpublished => __('Your website was taken offline'),
            default => __('Your website needs a few changes'),
        };
    }

    public function body(): string
    {
        return $this->approved ? __('Staff approved your website. Share your link!') : __('Note from staff: :note', ['note' => $this->note]);
    }

    public function url(): string
    {
        return route('member.website');
    }
}
