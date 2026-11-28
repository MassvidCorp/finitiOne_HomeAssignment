<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\VendorNotifierInterface;
use App\Data\SubOrderSnapshot;
use App\Enums\SubOrderStatus;

/** NotifyVendorJob's handler: notify the vendor, then have OrderService record the outcome. */
final class VendorNotificationService
{
    public function __construct(
        private readonly VendorNotifierInterface $notifier,
        private readonly OrderService $orders,
    ) {}

    public function notify(SubOrderSnapshot $subOrder): void
    {
        $this->notifier->notify($subOrder);
        $this->orders->markSubOrder($subOrder, SubOrderStatus::Notified);
    }

    /** All retries are spent: record it, so the order page stops waiting. */
    public function markFailed(SubOrderSnapshot $subOrder): void
    {
        $this->orders->markSubOrder($subOrder, SubOrderStatus::Failed);
    }
}
