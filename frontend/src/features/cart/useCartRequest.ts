import type { QuoteRequest } from '../../api/types';
import { useDebouncedValue } from '../../lib/useDebouncedValue';
import { useCart } from './CartContext';
import { toQuoteLines } from './cartReducer';

/** The cart as a quote request, debounced so a run of clicks sends one request. Null when empty. */
export function useCartRequest(delayMs = 300): QuoteRequest | null {
  const { cart } = useCart();
  const lines = toQuoteLines(useDebouncedValue(cart.lines, delayMs));

  return lines.length === 0 ? null : { lines };
}
