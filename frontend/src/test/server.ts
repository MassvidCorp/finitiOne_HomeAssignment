import { http, HttpResponse } from 'msw';
import { setupServer } from 'msw/node';
import type { AuthResponse, Category, Order, OrderHistory, ProductPage, Quote } from '../api/types';
import categories from './fixtures/categories.json';
import me from './fixtures/me.json';
import myOrders from './fixtures/my-orders.json';
import order from './fixtures/order-notified.json';
import products from './fixtures/products.json';
import quote from './fixtures/quote-golden.json';

// Fixtures are real responses recorded from the running API (signed in as Dana, Gold), so they
// match the contract.
export const fixtures = {
  categories: categories as Category[],
  products: products as ProductPage,
  me: me as AuthResponse,
  goldenQuote: quote as Quote,
  notifiedOrder: order as Order,
  myOrders: myOrders as OrderHistory,
};

export const api = (path: string) => `http://api.test/api${path}`;

/** Tests run signed in as Dana unless they swap this handler for asGuest. */
export const asGuest = http.get(api('/auth/me'), () => HttpResponse.json({ customer: null }));

export const server = setupServer(
  http.get('http://api.test/sanctum/csrf-cookie', () => new HttpResponse(null, { status: 204 })),
  http.get(api('/auth/me'), () => HttpResponse.json(fixtures.me)),
  http.get(api('/products'), () => HttpResponse.json(fixtures.products)),
  http.get(api('/categories'), () => HttpResponse.json(fixtures.categories)),
  http.post(api('/cart/quote'), () => HttpResponse.json(fixtures.goldenQuote)),
  http.get(api('/orders/:id'), () => HttpResponse.json(fixtures.notifiedOrder)),
  http.get(api('/me/orders'), () => HttpResponse.json(fixtures.myOrders)),
);

export function errorEnvelope(code: string, message: string, details?: Record<string, unknown>) {
  return { error: { code, message, ...(details ? { details } : {}) }, request_id: '01TESTREQUESTID0000000000' };
}
