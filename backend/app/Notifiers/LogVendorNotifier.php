<?php

declare(strict_types=1);

namespace App\Notifiers;

use App\Contracts\VendorNotifierInterface;
use App\Data\SubOrderSnapshot;
use Illuminate\Support\Facades\Log;

/** Simulates the vendor notification as a structured line in storage/logs/laravel.log. */
final class LogVendorNotifier implements VendorNotifierInterface
{
    #[\Override]
    public function notify(SubOrderSnapshot $subOrder): void
    {
        Log::info('vendor.notified', [
            'order_id' => $subOrder->orderId,
            'sub_order_id' => $subOrder->subOrderId,
            'vendor_id' => $subOrder->vendorId,
            'vendor_name' => $subOrder->vendorName,
            'vendor_email' => $subOrder->vendorEmail,
            'item_count' => $subOrder->itemCount,
            'subtotal_agorot' => $subOrder->subtotalAgorot,
            'discount_agorot' => $subOrder->discountAgorot,
            'total_agorot' => $subOrder->totalAgorot,
        ]);
    }
}
