import { Link } from 'react-router';
import type { QuoteLine } from '../../api/types';
import { Avatar } from '../../components/Avatar';
import { DiscountList } from '../../components/DiscountList';
import { EmptyState } from '../../components/EmptyState';
import { ErrorBanner } from '../../components/ErrorBanner';
import { Icon } from '../../components/Icon';
import { Money } from '../../components/Money';
import { SavingsNote } from '../../components/SavingsNote';
import { Spinner } from '../../components/Spinner';
import { Totals } from '../../components/Totals';
import { useCart } from './CartContext';
import { MAX_QUANTITY } from './cartReducer';
import { useCartRequest } from './useCartRequest';
import { useQuote } from './useQuote';

/** The cart with the live quote: chosen vendor, unit price and discounts per line. */
export function CartPanel() {
  const { cart } = useCart();
  const request = useCartRequest();
  const quote = useQuote(request);
  const quantities = Object.values(cart.lines);
  const units = quantities.reduce((sum, quantity) => sum + quantity, 0);

  return (
    <aside className="card cart" aria-labelledby="cart-title">
      <header className="cart__head">
        <h2 id="cart-title">Your cart</h2>
        {units > 0 && <span className="pill">{units} {units === 1 ? 'item' : 'items'}</span>}
      </header>
      {quote.isFetching && <span className="cart__progress" aria-hidden="true" />}
      {quantities.length === 0 ? (
        <EmptyState title="Your cart is empty." icon="cart">
          <p className="empty__text">Add a product to see its vendor, discounts and live total.</p>
        </EmptyState>
      ) : quote.isError ? (
        <div className="cart__section">
          <ErrorBanner error={quote.error} onRetry={() => void quote.refetch()} />
        </div>
      ) : quote.data === undefined ? (
        <Spinner label="Pricing your cart…" />
      ) : (
        <div className={quote.isPlaceholderData ? 'cart__body is-updating' : 'cart__body'} aria-busy={quote.isFetching}>
          <ul className="lines">
            {quote.data.lines.map((line) => (
              <CartLineRow key={line.product_id} line={line} quantity={cart.lines[line.product_id] ?? line.quantity} />
            ))}
          </ul>
          <div className="cart__summary">
            <Totals totals={quote.data.totals} />
            <SavingsNote agorot={quote.data.totals.savings_agorot} />
            <Link className="button button--primary button--block button--lg" to="/review">
              Review order
              <Icon name="arrowRight" size={17} />
            </Link>
            <p className="assurance">
              <Icon name="shield" size={14} />
              Prices are re-checked when you place the order.
            </p>
          </div>
        </div>
      )}
    </aside>
  );
}

function CartLineRow({ line, quantity }: { line: QuoteLine; quantity: number }) {
  const { dispatch } = useCart();
  const setQuantity = (value: number) => {
    dispatch({ type: 'setQuantity', productId: line.product_id, quantity: value });
  };

  return (
    <li className="line">
      <div className="line__head">
        <span className="line__name">{line.product_name}</span>
        <Money agorot={line.total_agorot} className="line__total" />
      </div>
      <p className="line__meta">
        <Avatar id={line.vendor.id} name={line.vendor.name} size="sm" />
        {line.vendor.name}
        <span className="dot" aria-hidden="true" />
        <Money agorot={line.unit_price_agorot} /> each
      </p>
      {line.savings_agorot > 0 && line.alternatives[0] && (
        <p className="line__saving">
          <Icon name="priceDown" size={13} />
          <Money agorot={line.savings_agorot} /> less than at {line.alternatives[0].vendor.name}
        </p>
      )}
      <DiscountList discounts={line.discounts} />
      <div className="line__controls">
        <div className="stepper">
          <button type="button" className="stepper__button" aria-label={`One fewer ${line.product_name}`} onClick={() => { setQuantity(quantity - 1); }}>
            <Icon name="minus" size={15} />
          </button>
          <input
            type="number"
            min={1}
            max={MAX_QUANTITY}
            value={quantity}
            aria-label={`Quantity of ${line.product_name}`}
            onChange={(e) => {
              setQuantity(Number(e.target.value));
            }}
          />
          <button type="button" className="stepper__button" aria-label={`One more ${line.product_name}`} onClick={() => { setQuantity(quantity + 1); }}>
            <Icon name="plus" size={15} />
          </button>
        </div>
        <button
          type="button"
          className="icon-button icon-button--danger"
          aria-label={`Remove ${line.product_name}`}
          title="Remove"
          onClick={() => { dispatch({ type: 'remove', productId: line.product_id }); }}
        >
          <Icon name="trash" size={16} />
        </button>
      </div>
    </li>
  );
}
