<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\OfferSelectionStrategyInterface;
use App\Data\Offer;
use App\Data\ProductOffers;
use App\Helpers\PriceComparison;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Owns vendor_products and v2:product:{id}. Builds each ProductOffers once: the strategy's winner
 * and the price comparison are stored with it. Products are cached the first time they are read.
 */
final class OfferService
{
    private const string PRODUCT_KEY = 'v2:product:';

    public function __construct(
        private readonly OfferSelectionStrategyInterface $strategy,
    ) {}

    /**
     * The given products with their best offer, keyed by product id. Products with no active
     * offer are absent. $fresh reads SQL Server and skips the cache (the order path).
     *
     * @param list<int> $productIds bounded by the caller (a page or a cart)
     * @return array<int, ProductOffers>
     */
    public function forProducts(array $productIds, bool $fresh = false): array
    {
        if ($fresh) {
            return $this->load($productIds);
        }

        // One round trip for every key, one query for the misses, one round trip to store them.
        $found = [];
        $missing = [];
        foreach (Cache::many(array_map(self::productKey(...), $productIds)) as $key => $entry) {
            if ($entry instanceof ProductOffers) {
                $found[$entry->productId] = $entry;
            } else {
                $missing[] = (int) substr((string) $key, strlen(self::PRODUCT_KEY));
            }
        }

        if ($missing !== []) {
            $loaded = $this->load($missing);
            $this->store($loaded);
            $found += $loaded;
        }

        return $found;
    }

    /** Change one offer's price and rebuild its product's cache entry. Two queries. */
    public function updatePrice(int $vendorProductId, int $priceAgorot): void
    {
        if ($priceAgorot < 1) {
            throw new InvalidArgumentException('A price must be at least 1 agora.');
        }

        /** @var object{product_id: string}|null $updated */
        $updated = DB::selectOne(
            'UPDATE vendor_products SET price_agorot = ?, updated_at = ? OUTPUT inserted.product_id WHERE id = ?',
            [$priceAgorot, now(), $vendorProductId],
            useReadPdo: false,
        );
        if ($updated === null) {
            throw new InvalidArgumentException("Offer {$vendorProductId} does not exist.");
        }

        $this->store($this->load([(int) $updated->product_id]));
    }

    /** @param array<int, ProductOffers> $products */
    private function store(array $products): void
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

    /**
     * The one offer query. SQL Server ranks each product's active offers on ix_vp_lookup, which is
     * already in price order, and returns only the winner's candidates: a product sold by 500
     * vendors costs PHP the same as one sold by 4.
     *
     * @param list<int> $productIds
     * @return array<int, ProductOffers> keyed by product id
     */
    private function load(array $productIds): array
    {
        $maxAlternatives = config()->integer('marketplace.comparison.max_alternatives');

        $ranked = DB::table('vendor_products')
            ->where('is_active', true)
            ->whereIn('product_id', $productIds)
            ->select(['id', 'product_id', 'vendor_id', 'price_agorot'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY product_id ORDER BY price_agorot, vendor_id) AS price_rank')
            ->selectRaw('COUNT(*) OVER (PARTITION BY product_id) AS offer_count');
        $rows = DB::query()->fromSub($ranked, 'o')
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->join('vendors as v', 'v.id', '=', 'o.vendor_id')
            ->where('o.price_rank', '<=', $maxAlternatives + 1)
            ->orderBy('o.product_id')
            ->orderBy('o.price_rank')
            ->get([
                'o.id as vendor_product_id', 'o.product_id', 'o.vendor_id', 'o.price_agorot', 'o.offer_count',
                'v.name as vendor_name', 'v.email as vendor_email',
                'p.sku', 'p.name as product_name', 'p.category_id', 'c.name as category_name',
            ]);

        $offers = [];
        $meta = [];
        foreach ($rows as $row) {
            /** @var object{vendor_product_id: string, product_id: string, vendor_id: string, price_agorot: string, offer_count: string, vendor_name: string, vendor_email: string, sku: string, product_name: string, category_id: string, category_name: string} $row */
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
        foreach ($offers as $productId => $candidates) {
            $row = $meta[$productId];
            $best = $this->strategy->select($candidates);
            $products[$productId] = new ProductOffers(
                productId: $productId,
                sku: $row->sku,
                name: $row->product_name,
                categoryId: (int) $row->category_id,
                categoryName: $row->category_name,
                offerCount: (int) $row->offer_count,
                best: $best,
                alternatives: PriceComparison::perUnit($candidates, $best, $maxAlternatives),
            );
        }

        return $products;
    }

    private static function productKey(int $productId): string
    {
        return self::PRODUCT_KEY . $productId;
    }
}
