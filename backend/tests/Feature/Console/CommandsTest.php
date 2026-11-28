<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Data\ProductOffers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\PendingCommand;
use InvalidArgumentException;
use Tests\TestCase;

final class CommandsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_catalog_warm_fills_every_product_entry_and_the_list(): void
    {
        $this->command('catalog:warm')->expectsOutput('Warmed 6 products.')->assertSuccessful();

        $this->assertCount(6, (array) Cache::get('v1:catalog'));
        $this->assertInstanceOf(ProductOffers::class, Cache::get('v1:product:6'));
    }

    public function test_set_price_changes_the_offer_and_the_cached_winner(): void
    {
        $this->command('catalog:warm')->assertSuccessful();

        $this->command('offers:set-price', ['offer' => 1, 'agorot' => 8_000])->expectsOutput('Price updated.')->assertSuccessful();

        $mouse = Cache::get('v1:product:1');
        $this->assertInstanceOf(ProductOffers::class, $mouse);
        $this->assertSame([1, 8_000], [$mouse->best->vendorId, $mouse->best->priceAgorot]);
    }

    public function test_set_price_refuses_an_unknown_offer(): void
    {
        $this->assertThrows(fn() => $this->command('offers:set-price', ['offer' => 999, 'agorot' => 100])->run(), InvalidArgumentException::class);
    }

    /** @param array<string, mixed> $parameters */
    private function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }
}
