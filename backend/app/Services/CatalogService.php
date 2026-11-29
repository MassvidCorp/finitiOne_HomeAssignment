<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\CategoryData;
use App\Data\ProductOffers;
use App\Data\ProductPage;
use App\Helpers\SearchTerms;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Browses the catalog: which products are on a page. What they cost comes from OfferService.
 * Reads categories, products and product_terms. Owns v1:categories and v1:first-page:{category}.
 */
final class CatalogService
{
    private const int MAX_SEARCH_TERMS = 5;

    public function __construct(
        private readonly OfferService $offers,
    ) {}

    /**
     * Products with at least one active offer. At most 1 query for the page and 1 for the products
     * missing from the cache, for any catalog size and any page.
     */
    public function page(?int $categoryId, string $search, ?int $cursor): ProductPage
    {
        $pageSize = config()->integer('marketplace.catalog.page_size');
        $terms = array_slice(SearchTerms::from($search), 0, self::MAX_SEARCH_TERMS);
        if ($terms === [] && trim($search) !== '') {
            return new ProductPage([], null); // only punctuation: nothing can match
        }

        $ids = $terms === [] && $cursor === null
            ? $this->firstPageIds($categoryId, $pageSize + 1)
            : $this->productIds($categoryId, $terms, $cursor, $pageSize + 1);
        $pageIds = array_slice($ids, 0, $pageSize);
        $products = $pageIds === [] ? [] : $this->offers->forProducts($pageIds);

        return new ProductPage(
            products: array_values(array_filter(array_map(static fn(int $id): ?ProductOffers => $products[$id] ?? null, $pageIds))),
            nextCursor: count($ids) > $pageSize ? $pageIds[$pageSize - 1] : null,
        );
    }

    /** @return list<CategoryData> by name */
    public function categories(): array
    {
        return Cache::remember('v1:categories', config()->integer('marketplace.cache_ttl.categories'), static fn(): array => array_values(
            DB::table('categories')->orderBy('name')->get(['id', 'name'])->map(static function (object $row): CategoryData {
                /** @var object{id: string, name: string} $row */
                return new CategoryData((int) $row->id, $row->name);
            })->all(),
        ));
    }

    /**
     * The landing pages take most of the traffic, so their ids (never their prices) are cached
     * briefly. An empty page isn't cached, so made-up category ids can't fill Redis.
     *
     * @return list<int>
     */
    private function firstPageIds(?int $categoryId, int $limit): array
    {
        $key = 'v1:first-page:' . ($categoryId ?? 'all');
        $cached = Cache::get($key);
        if (is_array($cached)) {
            /** @var list<int> $cached */
            return $cached;
        }

        $ids = $this->productIds($categoryId, [], null, $limit);
        if ($ids !== []) {
            Cache::put($key, $ids, config()->integer('marketplace.cache_ttl.first_page'));
        }

        return $ids;
    }

    /**
     * A seek from the cursor, never an offset, so page 4,000 costs the same as page 1. Every search
     * word must start a word of the product: "wire mou" finds "Wireless Mouse".
     *
     * @param list<string> $terms
     * @return list<int>
     */
    private function productIds(?int $categoryId, array $terms, ?int $cursor, int $limit): array
    {
        $query = DB::table('products as p')
            ->whereExists(static fn(Builder $q) => $q->selectRaw('1')->from('vendor_products as vp')
                ->whereColumn('vp.product_id', 'p.id')->where('vp.is_active', true))
            ->when($categoryId !== null, static fn(Builder $q) => $q->where('p.category_id', $categoryId))
            ->when($cursor !== null, static fn(Builder $q) => $q->where('p.id', '>', $cursor));
        foreach ($terms as $term) {
            $query->whereExists(static fn(Builder $q) => $q->selectRaw('1')->from('product_terms as t')
                ->whereColumn('t.product_id', 'p.id')->where('t.term', 'like', $term . '%'));
        }

        $query->select('p.id')->orderBy('p.id')->limit($limit);

        // A rare word and a common one need opposite plans, so each search gets its own plan instead
        // of reusing the one compiled for an earlier word.
        $sql = $query->toSql() . ($terms === [] ? '' : ' OPTION (RECOMPILE)');

        return array_map(static function (object $row): int {
            /** @var object{id: string} $row */
            return (int) $row->id;
        }, array_values(DB::select($sql, $query->getBindings())));
    }
}
