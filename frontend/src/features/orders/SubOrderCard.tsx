import type { SubOrder } from '../../api/types';
import { Avatar } from '../../components/Avatar';
import { DiscountList } from '../../components/DiscountList';
import { Money } from '../../components/Money';
import { PriceCompare } from '../../components/PriceCompare';
import { Totals } from '../../components/Totals';
import { formatDateTime } from '../../lib/format';

const STATUS_TEXT = { pending: 'Notifying vendor…', notified: 'Vendor notified', failed: 'Notification failed' } as const;

/** One vendor's sub-order: its items, totals and notification status. */
export function SubOrderCard({ subOrder, position }: { subOrder: SubOrder; position: string }) {
  return (
    <article className="card vendor">
      <header className="vendor__head">
        <Avatar id={subOrder.vendor.id} name={subOrder.vendor.name} />
        <div className="vendor__title">
          <p className="eyebrow">Sub-order {position}</p>
          <h2>{subOrder.vendor.name}</h2>
        </div>
        <div className="vendor__status">
          <span className={`badge badge--${subOrder.status}`}>
            <span className="badge__dot" aria-hidden="true" />
            {STATUS_TEXT[subOrder.status]}
          </span>
          {subOrder.notified_at && <span className="vendor__time">{formatDateTime(subOrder.notified_at)}</span>}
        </div>
      </header>
      <ul className="items">
        {subOrder.items.map((item) => (
          <li key={item.product_id} className="item">
            <div className="item__main">
              <span className="item__name">{item.product_name}</span>
              <span className="item__meta">
                {item.quantity} × <Money agorot={item.unit_price_agorot} />
              </span>
              <DiscountList discounts={item.discounts} />
              <PriceCompare
                chosen={subOrder.vendor}
                unitPriceAgorot={item.unit_price_agorot}
                alternatives={item.alternatives}
                caption={`${item.product_name}: prices when you ordered`}
              />
            </div>
            <Money agorot={item.total_agorot} className="item__total" />
          </li>
        ))}
      </ul>
      <div className="vendor__foot">
        <Totals totals={subOrder} label="Sub-order total" />
      </div>
    </article>
  );
}
