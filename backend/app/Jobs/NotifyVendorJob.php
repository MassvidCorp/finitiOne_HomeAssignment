<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Data\SubOrderSnapshot;
use App\Services\VendorNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** One per sub-order, dispatched after the order commits. Carries a snapshot, so it never queries to log. */
#[Tries(3)]
#[Backoff([5, 30, 120])]
#[Timeout(30)]
final class NotifyVendorJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SubOrderSnapshot $subOrder) {}

    public function handle(VendorNotificationService $notifications): void
    {
        $notifications->notify($this->subOrder);
    }

    public function failed(?Throwable $exception): void
    {
        app(VendorNotificationService::class)->markFailed($this->subOrder);
    }
}
