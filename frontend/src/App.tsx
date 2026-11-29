import { QueryClientProvider } from '@tanstack/react-query';
import { createBrowserRouter } from 'react-router';
// The DOM provider wires ReactDOM.flushSync in, which navigate(..., { flushSync }) needs (sign-out).
import { RouterProvider } from 'react-router/dom';
import { createQueryClient } from './api/queryClient';
import { CartProvider } from './features/cart/CartProvider';
import { routes } from './routes';

const queryClient = createQueryClient();
const router = createBrowserRouter(routes);

export function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <CartProvider>
        <RouterProvider router={router} />
      </CartProvider>
    </QueryClientProvider>
  );
}
