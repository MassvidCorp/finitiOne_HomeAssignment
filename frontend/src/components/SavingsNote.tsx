import { Icon } from './Icon';
import { Money } from './Money';

/** "You save ₪X": always measured against the next-cheapest vendor of each item (decision 28). */
export function SavingsNote({ agorot, verb = 'You save' }: { agorot: number; verb?: string }) {
  if (agorot <= 0) return null;

  return (
    <p className="savings">
      <Icon name="priceDown" size={16} />
      <span>
        {verb} <Money agorot={agorot} className="savings__amount" /> compared with the next-cheapest vendors
      </span>
    </p>
  );
}
