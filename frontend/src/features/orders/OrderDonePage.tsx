import { Link, useParams } from 'react-router';
import { Icon } from '../../components/Icon';

/** Shown right after checkout: the order went through, now back to shopping. */
export function OrderDonePage() {
  const { id = '' } = useParams();

  return (
    <section aria-labelledby="done-title" className="done">
      <div className="card done__card">
        <span className="done__icon">
          <Icon name="check" size={40} />
        </span>
        <h1 id="done-title">You're all set</h1>
        <p className="done__lead">Your order was placed, and every vendor is being notified.</p>
        <p className="done__number">
          Order number <code className="mono">{id}</code>
        </p>
        <Link to="/" className="button button--primary button--lg done__cta">
          Back to the catalog
          <Icon name="arrowRight" size={18} />
        </Link>
        <p className="done__links">
          <Link to={`/orders/${id}`}>View order details</Link>
          <span className="dot" aria-hidden="true" />
          <Link to="/account/orders">All my orders</Link>
        </p>
      </div>
    </section>
  );
}
