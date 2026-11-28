/** product id → quantity. Prices never live here: they always come from the quote. */
export type CartLines = Readonly<Record<number, number>>;

/** Who is shopping comes from the session, not the cart, so the cart survives signing in. */
export interface CartState {
  lines: CartLines;
}

export type CartAction =
  | { type: 'add'; productId: number }
  | { type: 'setQuantity'; productId: number; quantity: number }
  | { type: 'remove'; productId: number }
  | { type: 'clear' };

export const MAX_QUANTITY = 999;

export const emptyCart: CartState = { lines: {} };

export function cartReducer(state: CartState, action: CartAction): CartState {
  switch (action.type) {
    case 'add':
      return withQuantity(state, action.productId, (state.lines[action.productId] ?? 0) + 1);
    case 'setQuantity':
      return withQuantity(state, action.productId, action.quantity);
    case 'remove':
      return withQuantity(state, action.productId, 0);
    case 'clear':
      return { ...state, lines: {} };
  }
}

/** Quantities stay whole numbers within the API's 1–999; zero or less removes the line. */
function withQuantity(state: CartState, productId: number, quantity: number): CartState {
  const whole = Math.floor(quantity);
  const others = Object.fromEntries(Object.entries(state.lines).filter(([id]) => Number(id) !== productId));
  if (!Number.isFinite(whole) || whole < 1) return { ...state, lines: others };

  return { ...state, lines: { ...others, [productId]: Math.min(whole, MAX_QUANTITY) } };
}

/** The request body for the cart, sorted by product id so [A,B] and [B,A] share a cache entry. */
export function toQuoteLines(lines: CartLines): { product_id: number; quantity: number }[] {
  return Object.entries(lines)
    .map(([productId, quantity]) => ({ product_id: Number(productId), quantity }))
    .sort((a, b) => a.product_id - b.product_id);
}
