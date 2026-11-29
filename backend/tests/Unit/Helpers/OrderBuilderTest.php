<?php

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use App\Data\AppliedDiscount;
use App\Data\OfferAlternative;
use App\Data\OrderDraft;
use App\Data\PricedLine;
use App\Data\Quote;
use App\Data\VendorGroup;
use App\Exceptions\Domain\TotalsMismatch;
use App\Helpers\OrderBuilder;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Support\PricingFixtures;

final class OrderBuilderTest extends TestCase
{
    public function test_it_builds_one_sub_order_and_one_notification_per_vendor_with_linked_rows(): void
    {
        $draft = self::build(self::quote([self::group(1, 900), self::group(2, 900)], 1_800));

        $this->assertSame(['id-1', 'id-2', 'id-4'], [$draft->order['id'], ...array_column($draft->subOrders, 'id')]);
        $this->assertSame(['id-1', 'id-1'], array_column($draft->subOrders, 'order_id'));
        $this->assertSame(['id-2', 'id-4'], array_column($draft->items, 'sub_order_id'));
        $this->assertSame(['id-3', 'id-5'], array_column($draft->discounts, 'order_item_id'));
        $this->assertSame(['id-3', 'id-5'], array_column($draft->alternatives, 'order_item_id'));
        $this->assertSame(['id-2', 'id-4'], array_column($draft->snapshots, 'subOrderId'));
        $this->assertSame(['id-2', 'id-4'], array_column($draft->view->subOrders, 'id'));
    }

    public function test_a_sub_order_that_is_not_the_sum_of_its_lines_is_refused(): void
    {
        $this->expectException(TotalsMismatch::class);
        $this->expectExceptionMessage('vendor 1');

        self::build(self::quote([self::group(1, 901)], 901));
    }

    public function test_an_order_that_is_not_the_sum_of_its_sub_orders_is_refused(): void
    {
        $this->expectException(TotalsMismatch::class);
        $this->expectExceptionMessage('the order');

        self::build(self::quote([self::group(1, 900), self::group(2, 900)], 1_799));
    }

    private static function build(Quote $quote): OrderDraft
    {
        $next = 0;

        return OrderBuilder::build($quote, 1, 'key', 'fingerprint', new DateTimeImmutable('2026-01-01'), static function () use (&$next): string {
            return 'id-' . ++$next;
        });
    }

    /** @param non-empty-list<VendorGroup> $groups */
    private static function quote(array $groups, int $total): Quote
    {
        return new Quote('ILS', null, array_merge(...array_map(static fn(VendorGroup $g): array => $g->lines, $groups)), $groups, 1_000 * count($groups), 100 * count($groups), $total, 200);
    }

    /** One line of 1,000 − 100 = 900 agorot, in a group that claims $total. */
    private static function group(int $vendorId, int $total): VendorGroup
    {
        $line = new PricedLine(
            productId: $vendorId,
            productName: "Product {$vendorId}",
            categoryId: 1,
            quantity: 1,
            offer: PricingFixtures::offer($vendorId, 1_000),
            subtotalAgorot: 1_000,
            discounts: [new AppliedDiscount(1, 'category', 'Ten percent', 1_000, 100)],
            discountAgorot: 100,
            totalAgorot: 900,
            alternatives: [new OfferAlternative(9, 'Vendor 9', 1_200, 200)],
            savingsAgorot: 200,
        );

        return new VendorGroup($vendorId, "Vendor {$vendorId}", "v{$vendorId}@example.test", [$line], 1_000, 100, $total);
    }
}
