import type { OfferAlternative, VendorRef } from '../api/types';
import { Icon } from './Icon';
import { Money } from './Money';

/**
 * The chosen vendor against the others, cheapest first. All amounts come from the server:
 * `extra_cost_agorot` is already multiplied by the quantity (or per unit on a product).
 */
export function PriceCompare({
  chosen,
  unitPriceAgorot,
  alternatives,
  caption,
}: {
  chosen: VendorRef;
  unitPriceAgorot: number;
  alternatives: OfferAlternative[];
  caption: string;
}) {
  if (alternatives.length === 0) return <p className="compare__single">Only {chosen.name} sells this item.</p>;

  return (
    <table className="compare">
      <caption className="visually-hidden">{caption}</caption>
      <thead className="visually-hidden">
        <tr>
          <th scope="col">Vendor</th>
          <th scope="col">Unit price</th>
          <th scope="col">Difference</th>
        </tr>
      </thead>
      <tbody>
        <tr className="compare__row compare__row--chosen">
          <th scope="row">
            <Icon name="check" size={14} />
            {chosen.name}
          </th>
          <td>
            <Money agorot={unitPriceAgorot} />
          </td>
          <td>
            <span className="compare__pick">Our pick</span>
          </td>
        </tr>
        {alternatives.map((alt) => (
          <tr key={alt.vendor.id} className="compare__row">
            <th scope="row">{alt.vendor.name}</th>
            <td>
              <Money agorot={alt.unit_price_agorot} />
            </td>
            <td className="compare__extra">{alt.extra_cost_agorot > 0 ? <>+<Money agorot={alt.extra_cost_agorot} /></> : 'Same price'}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
