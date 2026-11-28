<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\SubOrderSnapshot;

interface VendorNotifierInterface
{
    public function notify(SubOrderSnapshot $subOrder): void;
}
