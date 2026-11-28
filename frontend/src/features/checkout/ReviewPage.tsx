import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, useNavigate } from 'react-router';
import type { Quote } from '../../api/types';
import { Avatar } from '../../components/Avatar';
import { CheckoutSteps } from '../../components/CheckoutSteps';
import { DiscountList } from '../../components/DiscountList';
import { EmptyState } from '../../components/EmptyState';
import { ErrorBanner } from '../../components/ErrorBanner';
import { Icon } from '../../components/Icon';
import { Money } from '../../components/Money';
import { PriceCompare } from '../../components/PriceCompare';
import { SavingsNote } from '../../components/SavingsNote';
import { Spinner } from '../../components/Spinner';
import { Totals } from '../../components/Totals';
import { useMe } from '../auth/useMe';
import { useCart } from '../cart/CartContext';
import { useCartRequest } from '../cart/useCartRequest';
import { quoteKey, useQuote } from '../cart/useQuote';
import { usePlaceOrder } from './usePlaceOrder';

/** The quote grouped by vendor (the sub-order preview), totals and Submit. */
export function ReviewPage() {
  const request = useCartRequest(0);
  const quote = useQuote(request);
  const placeOrder = usePlaceOrder();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const { dispatch } = useCart();
  const me = useMe();
  // One key per checkout attempt of this exact cart: a retry reuses it, a changed cart gets a new one.
  const [attempt, setAttempt] = useState<{ key: string; cart: string } | null>(null);
  const [pricesChanged, setPricesChanged] = useState(false);

  if (request === null) {
    return (
      <div className="narrow">
        <EmptyState title="There is nothing to review yet." icon="cart">
          <Link className="button button--secondary button--sm" to="/">
            <Icon name="arrowLeft" size={15} />
            Back to the catalog
          </Link>
        </EmptyState>
      </div>
    );
  }
  if (quote.isError) {
    return (
      <div className="narrow">
        <ErrorBanner error={quote.error} onRetry={() => void quote.refetch()} />
      </div>
    );
  }
  if (quote.data === undefined) return <Spinner label="Pricing your order…" />;

  const current = quote.data;
  const submit = () => {
    const cart = JSON.stringify(request);
    const key = attempt?.cart === cart ? attempt.key : crypto.randomUUID();
    setAttempt({ key, cart });
    placeOrder.mutate(
      { request: { ...request, expected_total_agorot: current.totals.total_agorot }, idempotencyKey: key },
      {
        onSuccess: (order) => {
          void navigate(`/orders/${order.id}/done`);
          dispatch({ type: 'clear' });
        },
        onError: (error) => {
          if (error.code === 'PRICE_CHANGED') {
            // Show the server's fresh prices; the next Submit confirms them with the same key.
            queryClient.setQueryData<Quote>(quoteKey(me.data?.id ?? null, request), error.details.quote as Quote);
            setPricesChanged(true);
          }
        },
      },
    );
  };
  const submitError = placeOrder.error?.code === 'PRICE_CHANGED' ? null : placeOrder.error;

  const vendorCount = current.vendors.length;

  return (
    <section aria-labelledby="review-title" className="checkout">
      <CheckoutSteps current={1} />
      <header className="page-head">
        <h1 id="review-title">Review your order</h1>
        <p className="page-head__lead">
          {current.customer ? (
            <>
              Shopping as <strong>{current.customer.name}</strong>.{' '}
            </>
          ) : (
            <>Standard prices shown: sign in to apply your loyalty discount. </>
          )}
          Your order is split into one sub-order per vendor, {vendorCount} in total, and each vendor is
          notified separately.
        </p>
      </header>
      <div className="checkout__layout">
        <div className="checkout__main">
          {pricesChanged && (
            <div className="banner banner--warning" role="status">
              <Icon name="alert" className="banner__icon" />
              <div className="banner__body">
                <p className="banner__title">Prices changed since you added these items.</p>
                <p className="banner__meta">Please check the new total and confirm again.</p>
              </div>
            </div>
          )}
          {current.vendors.map((vendor, index) => (
            <article key={vendor.vendor_id} className="card vendor">
              <header className="vendor__head">
                <Avatar id={vendor.vendor_id} name={vendor.vendor_name} />
                <div className="vendor__title">
                  <p className="eyebrow">
                    Sub-order {index + 1} of {vendorCount}
                  </p>
                  <h2>{vendor.vendor_name}</h2>
                </div>
                <Money agorot={vendor.total_agorot} className="vendor__total" />
              </header>
              <ul className="items">
                {current.lines
                  .filter((line) => line.vendor.id === vendor.vendor_id)
                  .map((line) => (
                    <li key={line.product_id} className="item">
                      <div className="item__main">
                        <span className="item__name">{line.product_name}</span>
                        <span className="item__meta">
                          {line.quantity} × <Money agorot={line.unit_price_agorot} />
                          {line.discount_agorot > 0 && (
                            <>
                              <span className="dot" aria-hidden="true" />
                              subtotal <Money agorot={line.subtotal_agorot} />
                            </>
                          )}
                        </span>
                        <DiscountList discounts={line.discounts} />
                        <PriceCompare
                          chosen={line.vendor}
                          unitPriceAgorot={line.unit_price_agorot}
                          alternatives={line.alternatives}
                          caption={`${line.product_name}: ${line.vendor.name} against the other vendors`}
                        />
                      </div>
                      <Money agorot={line.total_agorot} className="item__total" />
                    </li>
                  ))}
              </ul>
            </article>
          ))}
        </div>
        <aside className="card summary" aria-label="Order summary">
          <h2 className="summary__title">Order summary</h2>
          <Totals totals={current.totals} label="Total to pay" />
          <SavingsNote agorot={current.totals.savings_agorot} />
          {submitError && <ErrorBanner error={submitError} />}
          {me.data ? (
            <button
              type="button"
              className="button button--primary button--block button--lg"
              disabled={placeOrder.isPending || quote.isFetching}
              onClick={submit}
            >
              {placeOrder.isPending ? 'Placing order…' : pricesChanged ? 'Confirm new total' : 'Place order'}
            </button>
          ) : (
            <Link to="/login?next=%2Freview" className="button button--primary button--block button--lg">
              <Icon name="user" size={17} />
              Sign in to place your order
            </Link>
          )}
          <Link to="/" className="summary__back">
            <Icon name="arrowLeft" size={15} />
            Back to the catalog
          </Link>
          <ul className="summary__notes">
            <li>
              <Icon name="shield" size={15} />
              The total is confirmed by the server when you place the order.
            </li>
            <li>
              <Icon name="refresh" size={15} />
              Safe to retry: a repeated submit never creates a second order.
            </li>
          </ul>
        </aside>
      </div>
    </section>
  );
}
