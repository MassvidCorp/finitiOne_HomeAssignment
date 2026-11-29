import { EmptyState } from '../../components/EmptyState';
import { ErrorBanner } from '../../components/ErrorBanner';
import { Icon } from '../../components/Icon';
import { CartPanel } from '../cart/CartPanel';
import { ProductCard, ProductCardSkeleton } from './ProductCard';
import { MAX_SEARCH_LENGTH, useCatalogFilters } from './useCatalogFilters';
import { useCategories } from './useCategories';
import { useProducts } from './useProducts';

/** The product grid beside the cart panel with the live quote. */
export function CatalogPage() {
  const { filter, searchText, setCategory, setSearchText, clear } = useCatalogFilters();
  const categories = useCategories();
  const products = useProducts(filter);

  const visible = products.data?.pages.flatMap((page) => page.products) ?? [];
  const isFiltered = filter.categoryId !== null || filter.search !== '';

  return (
    <div className="layout">
      <section aria-labelledby="catalog-title" className="catalog">
        <header className="page-head">
          <p className="eyebrow">Catalog</p>
          <h1 id="catalog-title">Shop every vendor at once</h1>
          <p className="page-head__lead">
            Each product shows its lowest price across all vendors. Loyalty, category and volume discounts
            are applied live in your cart.
          </p>
        </header>

        <div className="toolbar">
          <select
            className="select"
            aria-label="Filter by category"
            value={filter.categoryId ?? ''}
            onChange={(e) => { setCategory(e.target.value === '' ? null : Number(e.target.value)); }}
          >
            <option value="">All categories</option>
            {categories.data?.map((category) => (
              <option key={category.id} value={category.id}>{category.name}</option>
            ))}
          </select>
          <label className="search">
            <Icon name="search" size={16} />
            <input
              type="search"
              placeholder="Search products or SKU"
              aria-label="Search products"
              maxLength={MAX_SEARCH_LENGTH}
              value={searchText}
              onChange={(e) => { setSearchText(e.target.value); }}
            />
          </label>
        </div>

        {products.isPending || (products.isPlaceholderData && visible.length === 0) ? (
          <div className="grid" role="status" aria-label="Loading products…">
            {[0, 1, 2, 3, 4, 5].map((i) => (
              <ProductCardSkeleton key={i} />
            ))}
          </div>
        ) : products.isError ? (
          <ErrorBanner error={products.error} onRetry={() => void products.refetch()} />
        ) : visible.length === 0 && !isFiltered ? (
          <EmptyState title="No products are available right now." />
        ) : visible.length === 0 ? (
          <EmptyState title="No products match your filters." icon="search">
            <button type="button" className="button button--ghost button--sm" onClick={clear}>
              Clear filters
            </button>
          </EmptyState>
        ) : (
          <div className={products.isPlaceholderData ? 'grid is-updating' : 'grid'} aria-busy={products.isPlaceholderData}>
            {visible.map((p) => (
              <ProductCard key={p.id} product={p} />
            ))}
          </div>
        )}
        {products.hasNextPage && !products.isPlaceholderData && (
          <div className="catalog__more">
            <button type="button" className="button button--secondary" disabled={products.isFetchingNextPage} onClick={() => void products.fetchNextPage()}>
              {products.isFetchingNextPage ? 'Loading…' : 'Show more products'}
            </button>
          </div>
        )}
      </section>
      <CartPanel />
    </div>
  );
}
