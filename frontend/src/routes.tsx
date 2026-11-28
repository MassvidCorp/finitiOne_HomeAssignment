import type { RouteObject } from 'react-router';
import { AppLayout } from './AppLayout';
import { LoginPage } from './features/auth/LoginPage';
import { RegisterPage } from './features/auth/RegisterPage';
import { RequireAuth } from './features/auth/RequireAuth';
import { CatalogPage } from './features/catalog/CatalogPage';
import { ReviewPage } from './features/checkout/ReviewPage';
import { MyOrdersPage } from './features/orders/MyOrdersPage';
import { OrderDonePage } from './features/orders/OrderDonePage';
import { OrderPage } from './features/orders/OrderPage';

export const routes: RouteObject[] = [
  {
    element: <AppLayout />,
    children: [
      { path: '/', element: <CatalogPage /> },
      // Guests can review a priced cart; placing the order asks them to sign in.
      { path: '/review', element: <ReviewPage /> },
      { path: '/login', element: <LoginPage /> },
      { path: '/register', element: <RegisterPage /> },
      { path: '/account/orders', element: <RequireAuth><MyOrdersPage /></RequireAuth> },
      { path: '/orders/:id', element: <RequireAuth><OrderPage /></RequireAuth> },
      { path: '/orders/:id/done', element: <RequireAuth><OrderDonePage /></RequireAuth> },
    ],
  },
];
