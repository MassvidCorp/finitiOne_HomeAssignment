import { Link, useParams } from 'react-router';
import { ErrorBanner } from '../../components/ErrorBanner';
import { Icon } from '../../components/Icon';
import { SavingsNote } from '../../components/SavingsNote';
import { Spinner } from '../../components/Spinner';
import { Totals } from '../../components/Totals';
import { formatDateTime } from '../../lib/format';
import { SubOrderCard } from './SubOrderCard';
import { useOrder } from './useOrder';

/** The order with its sub-orders, polling while any is pending. */
export function OrderPage() {
  const { id = '' } = useParams();
  const order = useOrder(id);

  if (order.isPending) return <Spinner label="Loading your order…" />;
  if (order.isError) {
    return (
      <div className="narrow">
        <ErrorBanner error={order.error} onRetry={() => void order.refetch()} />
        <Link to="/" className="summary__back">
          <Icon name="arrowLeft" size={15} />
          Back to the catalog
        </Link>
      </div>
    );
  }

  const o = order.data;
  const total = o.sub_orders.length;
  const notified = o.sub_orders.filter((s) => s.status === 'notified').length;
  const pending = o.sub_orders.filter((s) => s.status === 'pending').length;
  const progress = total === 0 ? 100 : Math.round((notified / total) * 100);

  return (
    <section aria-labelledby="order-title" className="checkout">
      <nav className="breadcrumb" aria-label="Breadcrumb">
        <Link to="/account/orders">My orders</Link>
        <Icon name="chevronRight" size={14} />
        <span aria-current="page">Order {o.id.slice(-8)}</span>
      </nav>
      <div className="card confirmation">
        <span className="confirmation__icon">
          <Icon name="check" size={28} />
        </span>
        <div className="confirmation__text">
          <h1 id="order-title">Order placed</h1>
          <p className="page-head__lead">
            {pending > 0
              ? `Your order is in. We're notifying ${String(pending)} of ${String(total)} vendors now.`
              : `Your order is in, and all ${String(total)} vendors have been notified.`}
          </p>
        </div>
        <Link to="/" className="button button--primary button--lg confirmation__cta">
          <Icon name="cart" size={18} />
          Continue shopping
          <Icon name="arrowRight" size={17} />
        </Link>
        <dl className="facts">
          <div>
            <dt>Order number</dt>
            <dd><code className="mono">{o.id}</code></dd>
          </div>
          <div>
            <dt>Placed</dt>
            <dd>{formatDateTime(o.created_at)}</dd>
          </div>
          <div>
            <dt>Vendors</dt>
            <dd>{total}</dd>
          </div>
        </dl>
        <div className="progress" aria-label="Vendor notifications">
          <div className="progress__label">
            <span>Vendor notifications</span>
            <span>{notified} of {total} sent</span>
          </div>
          <div className="progress__track">
            <span className="progress__bar" style={{ width: `${String(progress)}%` }} />
          </div>
        </div>
      </div>
      <div className="checkout__layout">
        <div className="checkout__main">
          {o.sub_orders.map((s, index) => (
            <SubOrderCard key={s.id} subOrder={s} position={`${String(index + 1)} of ${String(total)}`} />
          ))}
        </div>
        <aside className="card summary" aria-label="Order summary">
          <h2 className="summary__title">Order summary</h2>
          <Totals totals={o} label="Order total" />
          <SavingsNote agorot={o.savings_agorot} verb="You saved" />
          <Link to="/" className="button button--primary button--block button--lg">
            Back to the catalog
            <Icon name="arrowRight" size={17} />
          </Link>
        </aside>
      </div>
    </section>
  );
}
