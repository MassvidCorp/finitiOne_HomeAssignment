<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\OfferSelectionStrategyInterface;
use App\Data\Offer;
use App\Data\ProductOffers;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Owns vendor_products and every cache key derived from it: v1:product:{id} and v1:catalog.
 * Builds each ProductOffers once, choosing its winner with the strategy at build time.
 */
final class OfferService
{
    private const string CATALOG_KEY = 'v1:catalog';

    public function __construct(
        private readonly OfferSelectionStrategyInterface $strategy,
    ) {}

    /**
     * The given products with their active offers, keyed by product id. Products with no active
     * offer are absent. $fresh reads SQL Server and skips the cache (the order path).
     *
     * @param list<int> $productIds
     * @return array<int, ProductOffers>
     */
    public function forProducts(array $productIds, bool $fresh = false): array
    {
        if ($fresh) {
            return $this->load(static fn(Builder $q): Builder => $q->whereIn('p.id', $productIds));
        }

        // One round trip for every key, one query for the misses, one round trip to store them.
        $found = [];
        $missing = [];
        foreach (Cache::many(array_map(self::productKey(...), $productIds)) as $key => $entry) {
            if ($entry instanceof ProductOffers) {
                $found[$entry->productId] = $entry;
            } else {
                $missing[] = self::productIdFromKey((string) $key);
            }
        }

        if ($missing !== []) {
            $loaded = $this->load(static fn(Builder $q): Builder => $q->whereIn('p.id', $missing));
            $this->storeProducts($loaded);
            $found += $loaded;
        }

        return $found;
    }

    /** @return list<ProductOffers> every product that has at least one active offer, by product id */
    public function catalog(): array
    {
        $catalog = Cache::get(self::CATALOG_KEY);
        if (is_array($catalog)) {
            /** @var list<ProductOffers> $catalog */
            return $catalog;
        }

        $this->warm();

        /** @var list<ProductOffers> */
        return Cache::get(self::CATALOG_KEY, []);
    }

    /** Rebuild every v1:product:* entry and v1:catalog in one query. Returns the product count. */
    public function warm(): int
    {
        $products = $this->load(static fn(Builder $q): Builder => $q);

        $this->storeProducts($products);
        Cache::put(self::CATALOG_KEY, array_values($products), config()->integer('marketplace.cache_ttl.catalog'));

        return count($products);
    }

    /** Change one offer's price and rebuild the keys it affects in place. Two queries. */
    public function updatePrice(int $vendorProductId, int $priceAgorot): void
    {
        if ($priceAgorot < 1) {
            throw new InvalidArgumentException('A price must be at least 1 agora.');
        }

        $updated = DB::table('vendor_products')
            ->where('id', $vendorProductId)
            ->update(['price_agorot' => $priceAgorot, 'updated_at' => now()]);
        if ($updated === 0) {
            throw new InvalidArgumentException("Offer {$vendorProductId} does not exist.");
        }

        $productOf = static fn(Builder $sub): Builder => $sub->select('product_id')->from('vendor_products')->where('id', $vendorProductId);
        $rebuilt = $this->load(static fn(Builder $q): Builder => $q->whereIn('p.id', $productOf));
        $product = reset($rebuilt) ?: null;

        if ($product !== null) {
            $this->storeProducts([$product->productId => $product]);
        }
        $this->replaceInCatalog($product);
    }

    /** @param array<int, ProductOffers> $products */
    private function storeProducts(array $products): void
    {
        if ($products === []) {
            return;
        }
        $entries = [];
        foreach ($products as $id => $product) {
            $entries[self::productKey($id)] = $product;
        }
        Cache::putMany($entries, config()->integer('marketplace.cache_ttl.product'));
    }

    /** Swap one product's entry inside v1:catalog without re-reading the whole catalog. */
    private function replaceInCatalog(?ProductOffers $product): void
    {
        $catalog = Cache::get(self::CATALOG_KEY);
        if (! is_array($catalog)) {
            $this->warm();

            return;
        }

        $byId = [];
        foreach ($catalog as $entry) {
            if ($entry instanceof ProductOffers) {
                $byId[$entry->productId] = $entry;
            }
        }
        if ($product !== null) {
            $byId[$product->productId] = $product;
        }
        ksort($byId);

        Cache::put(self::CATALOG_KEY, array_values($byId), config()->integer('marketplace.cache_ttl.catalog'));
    }

    /**
     * The one offer query: every active offer of the selected products, joined to its product,
     * category and vendor. Served by ix_vp_lookup (product_id, is_active) INCLUDE (vendor_id, price_agorot).
     *
     * @param Closure(Builder): Builder $scope narrows the products
     * @return array<int, ProductOffers> keyed by product id, ordered by product id
     */
    private function load(Closure $scope): array
    {
        $query = DB::table('vendor_products as vp')
            ->join('products as p', 'p.id', '=', 'vp.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->join('vendors as v', 'v.id', '=', 'vp.vendor_id')
            ->where('vp.is_active', true)
            ->orderBy('p.id')
            ->orderBy('vp.vendor_id')
            ->select([
                'vp.id as vendor_product_id', 'vp.vendor_id', 'vp.price_agorot',
                'v.name as vendor_name', 'v.email as vendor_email',
                'p.id as product_id', 'p.sku', 'p.name as product_name',
                'p.category_id', 'c.name as category_name',
            ]);

        $offers = [];
        $meta = [];
        foreach ($scope($query)->get() as $row) {
            /** @var object{vendor_product_id: string, vendor_id: string, price_agorot: string, vendor_name: string, vendor_email: string, product_id: string, sku: string, product_name: string, category_id: string, category_name: string} $row */
            $productId = (int) $row->product_id;
            $offers[$productId][] = new Offer(
                vendorProductId: (int) $row->vendor_product_id,
                vendorId: (int) $row->vendor_id,
                vendorName: $row->vendor_name,
                vendorEmail: $row->vendor_email,
                priceAgorot: (int) $row->price_agorot,
            );
            $meta[$productId] = $row;
        }

        $products = [];
        foreach ($offers as $productId => $list) {
            $row = $meta[$productId];
            $products[$productId] = new ProductOffers(
                productId: $productId,
                sku: $row->sku,
                name: $row->product_name,
                categoryId: (int) $row->category_id,
                categoryName: $row->category_name,
                offers: $list,
                best: $this->strategy->select($list),
            );
        }

        return $products;
    }

    private static function productKey(int $productId): string
    {
        return "v1:product:{$productId}";
    }

    private static function productIdFromKey(string $key): int
    {
        return (int) substr($key, strlen('v1:product:'));
    }
}
