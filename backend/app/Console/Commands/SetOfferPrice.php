<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OfferService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('offers:set-price {offer : vendor_products id} {agorot : the new price in agorot}')]
#[Description('Change one offer\'s price and rebuild the cache entries it affects')]
final class SetOfferPrice extends Command
{
    public function handle(OfferService $offers): int
    {
        $offers->updatePrice((int) $this->argument('offer'), (int) $this->argument('agorot'));
        $this->info('Price updated.');

        return self::SUCCESS;
    }
}
