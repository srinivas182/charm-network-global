<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

final class CourseCompleted extends AlertNotification
{
    public function __construct(public readonly string $course, public readonly string $slug) {}

    public function type(): string
    {
        return AlertType::ACADEMY;
    }

    public function title(): string
    {
        return __('Course complete: :course', ['course' => $this->course]);
    }

    public function body(): string
    {
        return __('Well done! Your certificate is ready in the Academy.');
    }

    public function url(): string
    {
        return route('member.academy.course', $this->slug);
    }
}
