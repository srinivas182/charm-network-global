<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

final class SiteLeadReceived extends AlertNotification
{
    public function __construct(public readonly string $name) {}

    public function type(): string
    {
        return AlertType::SITE_LEAD;
    }

    public function title(): string
    {
        return __(':name asked you a question', ['name' => $this->name]);
    }

    public function body(): string
    {
        return __(':name left a question on your website. Reply soon: people who hear back within a day are far more likely to buy.', ['name' => $this->name]);
    }

    public function url(): string
    {
        return route('member.website', ['tab' => 'questions']);
    }
}
