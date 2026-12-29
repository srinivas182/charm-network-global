<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

/** Sprint 29g · A package of the member's own clothing order shipped or was delivered. */
final class ClothingShipped extends AlertNotification
{
    public function __construct(public readonly string $orderName, public readonly bool $delivered, public readonly ?string $trackingUrl) {}

    public function type(): string
    {
        return AlertType::CLOTHING_SHIPPED;
    }

    public function title(): string
    {
        return $this->delivered ? __('Your clothing order was delivered') : __('Your clothing order is on its way');
    }

    public function body(): string
    {
        return $this->delivered
            ? __('A package from order :order was delivered.', ['order' => $this->orderName])
            : __('A package from order :order has shipped. Track it in My orders.', ['order' => $this->orderName]);
    }

    public function url(): string
    {
        return route('member.orders');
    }
}
