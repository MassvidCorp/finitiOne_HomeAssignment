import type { AppliedDiscount } from '../api/types';
import { Icon } from './Icon';
import { Money } from './Money';

/** The discounts on one line, in the order the engine applied them. */
export function DiscountList({ discounts }: { discounts: AppliedDiscount[] }) {
  if (discounts.length === 0) return null;

  return (
    <ul className="discounts">
      {discounts.map((d) => (
        <li key={d.rule_key} className="discounts__item">
          <span className="discounts__label">
            <Icon name="tag" size={13} />
            {d.label}
          </span>
          <span className="discounts__amount">
            −<Money agorot={d.amount_agorot} />
          </span>
        </li>
      ))}
    </ul>
  );
}
