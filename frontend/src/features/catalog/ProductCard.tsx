import type { Product } from '../../api/types';
import { Avatar } from '../../components/Avatar';
import { Icon, type IconName } from '../../components/Icon';
import { Money } from '../../components/Money';
import { PriceCompare } from '../../components/PriceCompare';
import { useCart } from '../cart/CartContext';

const CATEGORY_ICON: Record<string, IconName> = { Electronics: 'device', Books: 'book' };

/** One product: its best offer, vendor and price, with add-to-cart. */
export function ProductCard({ product }: { product: Product }) {
  const { cart, dispatch } = useCart();
  const inCart = cart.lines[product.id] ?? 0;
  const others = product.offer_count - 1;

  return (
    <article className="card product">
      <div className={`product__visual product__visual--tint-${String(product.category.id % 4)}`}>
        <Icon name={CATEGORY_ICON[product.category.name] ?? 'box'} size={40} />
        <span className="product__sku">{product.sku}</span>
        {inCart > 0 && (
          <span className="product__in-cart">
            <Icon name="check" size={13} />
            {inCart} in cart
          </span>
        )}
      </div>
      <div className="product__body">
        <p className="product__category">{product.category.name}</p>
        <h2 className="product__name">{product.name}</h2>
        <div className="product__vendor">
          <Avatar id={product.best_offer.vendor.id} name={product.best_offer.vendor.name} size="sm" />
          <span className="product__vendor-name">{product.best_offer.vendor.name}</span>
          {others > 0 && (
            <span className="product__offers" title="The lowest price among every vendor that sells it">
              Best of {product.offer_count} offers
            </span>
          )}
        </div>
        {product.other_offers.length > 0 && (
          <details className="product__compare">
            <summary>
              Compare {product.offer_count} vendors
              <Icon name="chevronDown" size={14} className="product__compare-chevron" />
            </summary>
            <PriceCompare
              chosen={product.best_offer.vendor}
              unitPriceAgorot={product.best_offer.price_agorot}
              alternatives={product.other_offers}
              caption={`${product.name}: price at each vendor`}
            />
          </details>
        )}
        <div className="product__foot">
          <div className="product__price-block">
            <span className="product__price-caption">Best price</span>
            <Money agorot={product.best_offer.price_agorot} className="product__price" />
          </div>
          <button
            type="button"
            className="button button--icon-text"
            aria-label={`Add ${product.name} to cart`}
            onClick={() => {
              dispatch({ type: 'add', productId: product.id });
            }}
          >
            <Icon name="plus" size={16} />
            Add
          </button>
        </div>
      </div>
    </article>
  );
}

export function ProductCardSkeleton() {
  return (
    <div className="card product product--skeleton" aria-hidden="true">
      <div className="product__visual skeleton" />
      <div className="product__body">
        <span className="skeleton skeleton--line" style={{ width: '35%' }} />
        <span className="skeleton skeleton--line skeleton--lg" style={{ width: '75%' }} />
        <span className="skeleton skeleton--line" style={{ width: '55%' }} />
        <span className="skeleton skeleton--line skeleton--lg" style={{ width: '40%', marginBlockStart: '1rem' }} />
      </div>
    </div>
  );
}
