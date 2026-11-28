import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import { createMemoryRouter } from 'react-router';
import { RouterProvider } from 'react-router/dom';
import { CartProvider } from '../features/cart/CartProvider';
import type { CartState } from '../features/cart/cartReducer';
import { routes } from '../routes';

/** The real routes and providers at a path, with an optional cart already saved. */
export function renderApp(path: string, cart?: CartState) {
  if (cart) localStorage.setItem('marketplace.cart.v1', JSON.stringify(cart));
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const router = createMemoryRouter(routes, { initialEntries: [path] });
  render(
    <QueryClientProvider client={queryClient}>
      <CartProvider>
        <RouterProvider router={router} />
      </CartProvider>
    </QueryClientProvider>,
  );
  return { router, queryClient };
}

export const goldenCart: CartState = { lines: { 1: 1, 2: 5, 3: 2 } };
