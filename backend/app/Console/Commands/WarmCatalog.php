<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OfferService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('catalog:warm')]
#[Description('Rebuild every product cache entry and the product list (runs on container start)')]
final class WarmCatalog extends Command
{
    public function handle(OfferService $offers): int
    {
        $this->info("Warmed {$offers->warm()} products.");

        return self::SUCCESS;
    }
}
