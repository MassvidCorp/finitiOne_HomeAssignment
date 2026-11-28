import type { ReactNode } from 'react';
import { Link } from 'react-router';
import type { OrderSummary } from '../../api/types';
import { EmptyState } from '../../components/EmptyState';
import { ErrorBanner } from '../../components/ErrorBanner';
import { Icon } from '../../components/Icon';
import { Money } from '../../components/Money';
import { Spinner } from '../../components/Spinner';
import { formatDateTime } from '../../lib/format';
import { useMyOrders } from './useMyOrders';

const PREVIEW_ITEMS = 2;

/** Order history: lifetime totals on top, then every order, newest first. */
export function MyOrdersPage() {
  const history = useMyOrders();

  return (
    <section aria-labelledby="orders-title" className="account">
      <header className="page-head">
        <p className="eyebrow">Your account</p>
        <h1 id="orders-title">My orders</h1>
        <p className="page-head__lead">Every order you placed, what it cost, and what you saved by letting us pick the vendor.</p>
      </header>

      {history.isPending ? (
        <Spinner label="Loading your orders…" />
      ) : history.isError ? (
        <ErrorBanner error={history.error} onRetry={() => void history.refetch()} />
      ) : (
        <OrdersBody pages={history.data.pages} />
      )}

      {history.hasNextPage && (
        <div className="account__more">
          <button type="button" className="button button--secondary" disabled={history.isFetchingNextPage} onClick={() => void history.fetchNextPage()}>
            {history.isFetchingNextPage ? 'Loading…' : 'Show older orders'}
          </button>
        </div>
      )}
    </section>
  );
}

function OrdersBody({ pages }: { pages: { orders: OrderSummary[]; summary: { orders_count: number; spent_agorot: number; discount_agorot: number; savings_agorot: number } }[] }) {
  const summary = pages[0]?.summary;
  const orders = pages.flatMap((page) => page.orders);

  if (summary === undefined || orders.length === 0) {
    return (
      <div className="account__empty">
        <EmptyState title="You haven't placed an order yet." icon="box">
          <Link to="/" className="button button--primary button--sm">
            Browse the catalog
          </Link>
        </EmptyState>
      </div>
    );
  }

  return (
    <>
      <dl className="stats">
        <Stat label="Orders" value={String(summary.orders_count)} />
        <Stat label="Total spent" value={<Money agorot={summary.spent_agorot} />} />
        <Stat label="Discounts" value={<Money agorot={summary.discount_agorot} />} tone="saving" />
        <Stat label="Saved vs other vendors" value={<Money agorot={summary.savings_agorot} />} tone="highlight" icon />
      </dl>
      <ul className="order-list">
        {orders.map((order) => (
          <OrderRow key={order.id} order={order} />
        ))}
      </ul>
    </>
  );
}

function Stat({ label, value, tone, icon = false }: { label: string; value: ReactNode; tone?: 'saving' | 'highlight'; icon?: boolean }) {
  return (
    <div className={tone ? `stat stat--${tone}` : 'stat'}>
      <dt>
        {icon && <Icon name="priceDown" size={14} />}
        {label}
      </dt>
      <dd>{value}</dd>
    </div>
  );
}

function OrderRow({ order }: { order: OrderSummary }) {
  const shown = order.items.slice(0, PREVIEW_ITEMS);
  const more = order.items.length - shown.length;
  const status =
    order.failed_count > 0
      ? { tone: 'failed', text: `${String(order.failed_count)} notification failed` }
      : order.pending_count > 0
        ? { tone: 'pending', text: `Notifying ${String(order.pending_count)} of ${String(order.vendor_count)}` }
        : { tone: 'notified', text: 'All vendors notified' };

  return (
    <li>
      <Link to={`/orders/${order.id}`} className="card order-row">
        <div className="order-row__main">
          <p className="order-row__items">
            {shown.map((item) => `${item.product_name} × ${String(item.quantity)}`).join(', ')}
            {more > 0 && <span className="order-row__more"> +{more} more</span>}
          </p>
          <p className="order-row__meta">
            {formatDateTime(order.created_at)}
            <span className="dot" aria-hidden="true" />
            {order.vendor_count} {order.vendor_count === 1 ? 'vendor' : 'vendors'}
            <span className="dot" aria-hidden="true" />
            <code className="mono">{order.id.slice(-8)}</code>
          </p>
        </div>
        <span className={`badge badge--${status.tone}`}>
          <span className="badge__dot" aria-hidden="true" />
          {status.text}
        </span>
        <div className="order-row__money">
          <Money agorot={order.total_agorot} className="order-row__total" />
          {order.savings_agorot > 0 && (
            <span className="order-row__saved">
              saved <Money agorot={order.savings_agorot} />
            </span>
          )}
        </div>
        <Icon name="chevronRight" size={18} className="order-row__chevron" />
      </Link>
    </li>
  );
}
