import { useEffect, useReducer, type ReactNode } from 'react';
import { CartContext } from './CartContext';
import { cartReducer, emptyCart, type CartState } from './cartReducer';

const STORAGE_KEY = 'marketplace.cart.v1';

function restore(): CartState {
  try {
    const stored: unknown = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null');
    if (typeof stored === 'object' && stored !== null && 'lines' in stored && typeof stored.lines === 'object' && stored.lines !== null) {
      return { lines: stored.lines as CartState['lines'] };
    }
  } catch {
    // An unreadable entry is ignored: the cart starts empty.
  }
  return emptyCart;
}

/** Holds the cart and keeps it in localStorage, so a reload doesn't lose it. */
export function CartProvider({ children }: { children: ReactNode }) {
  const [cart, dispatch] = useReducer(cartReducer, undefined, restore);

  // localStorage is an external system: syncing to it is what Effects are for.
  useEffect(() => {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
  }, [cart]);

  return <CartContext value={{ cart, dispatch }}>{children}</CartContext>;
}
