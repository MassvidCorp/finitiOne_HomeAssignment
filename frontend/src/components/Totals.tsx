import type { Totals as TotalsData } from '../api/types';
import { Money } from './Money';

export function Totals({ totals, label = 'Total' }: { totals: TotalsData; label?: string }) {
  return (
    <dl className="totals">
      <div className="totals__row">
        <dt>Subtotal</dt>
        <dd><Money agorot={totals.subtotal_agorot} /></dd>
      </div>
      {totals.discount_agorot > 0 && (
        <div className="totals__row totals__row--saving">
          <dt>Discounts</dt>
          <dd>−<Money agorot={totals.discount_agorot} /></dd>
        </div>
      )}
      <div className="totals__row totals__row--grand">
        <dt>{label}</dt>
        <dd><Money agorot={totals.total_agorot} /></dd>
      </div>
    </dl>
  );
}
