import { describe, expect, it } from 'vitest';
import { cartReducer, emptyCart, MAX_QUANTITY, toQuoteLines } from './cartReducer';

describe('cartReducer', () => {
  it('adds a product, then increments it', () => {
    const once = cartReducer(emptyCart, { type: 'add', productId: 3 });
    expect(cartReducer(once, { type: 'add', productId: 3 }).lines).toEqual({ 3: 2 });
  });

  it('keeps quantities whole and within 1–999', () => {
    const cart = { lines: { 1: 2 } };
    expect(cartReducer(cart, { type: 'setQuantity', productId: 1, quantity: 5000 }).lines).toEqual({ 1: MAX_QUANTITY });
    expect(cartReducer(cart, { type: 'setQuantity', productId: 1, quantity: 3.7 }).lines).toEqual({ 1: 3 });
  });

  it.each([0, -2, Number.NaN])('removes the line when the quantity becomes %s', (quantity) => {
    const cart = { lines: { 1: 2, 2: 1 } };
    expect(cartReducer(cart, { type: 'setQuantity', productId: 1, quantity }).lines).toEqual({ 2: 1 });
  });

  it('clears the lines but keeps the customer', () => {
    expect(cartReducer({ lines: { 1: 1 } }, { type: 'clear' })).toEqual({ lines: {} });
  });

  it('builds the request lines sorted by product id, so equal carts share a query key', () => {
    expect(toQuoteLines({ 3: 2, 1: 1 })).toEqual([
      { product_id: 1, quantity: 1 },
      { product_id: 3, quantity: 2 },
    ]);
  });
});
