import { useState } from 'react';
import { EmptyState } from '../../components/EmptyState';
import { ErrorBanner } from '../../components/ErrorBanner';
import { Icon } from '../../components/Icon';
import { CartPanel } from '../cart/CartPanel';
import { ProductCard, ProductCardSkeleton } from './ProductCard';
import { useProducts } from './useProducts';

const ALL = 'all';

/** The product grid beside the cart panel with the live quote. */
export function CatalogPage() {
  const products = useProducts();
  const [category, setCategory] = useState<string>(ALL);
  const [search, setSearch] = useState('');

  const all = products.data ?? [];
  const categories = [...new Map(all.map((p) => [String(p.category.id), p.category.name])).entries()];
  const term = search.trim().toLowerCase();
  const visible = all.filter(
    (p) =>
      (category === ALL || String(p.category.id) === category) &&
      (term === '' || p.name.toLowerCase().includes(term) || p.sku.toLowerCase().includes(term)),
  );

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

        {products.isSuccess && all.length > 0 && (
          <div className="toolbar">
            <div className="segmented" role="group" aria-label="Filter by category">
              <SegmentButton active={category === ALL} onClick={() => { setCategory(ALL); }} label="All" count={all.length} />
              {categories.map(([id, name]) => (
                <SegmentButton
                  key={id}
                  active={category === id}
                  onClick={() => { setCategory(id); }}
                  label={name}
                  count={all.filter((p) => String(p.category.id) === id).length}
                />
              ))}
            </div>
            <label className="search">
              <Icon name="search" size={16} />
              <input
                type="search"
                placeholder="Search products or SKU"
                aria-label="Search products"
                value={search}
                onChange={(e) => { setSearch(e.target.value); }}
              />
            </label>
          </div>
        )}

        {products.isPending ? (
          <div className="grid" role="status" aria-label="Loading products…">
            {[0, 1, 2, 3, 4, 5].map((i) => (
              <ProductCardSkeleton key={i} />
            ))}
          </div>
        ) : products.isError ? (
          <ErrorBanner error={products.error} onRetry={() => void products.refetch()} />
        ) : all.length === 0 ? (
          <EmptyState title="No products are available right now." />
        ) : visible.length === 0 ? (
          <EmptyState title="No products match your filters." icon="search">
            <button type="button" className="button button--ghost button--sm" onClick={() => { setCategory(ALL); setSearch(''); }}>
              Clear filters
            </button>
          </EmptyState>
        ) : (
          <div className="grid">
            {visible.map((p) => (
              <ProductCard key={p.id} product={p} />
            ))}
          </div>
        )}
      </section>
      <CartPanel />
    </div>
  );
}

function SegmentButton({ active, onClick, label, count }: { active: boolean; onClick: () => void; label: string; count: number }) {
  return (
    <button type="button" className="segmented__item" aria-pressed={active} onClick={onClick}>
      {label}
      <span className="segmented__count">{count}</span>
    </button>
  );
}
