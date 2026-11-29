import { apiFetch } from './client';
import type {
  AuthResponse,
  Category,
  LoginRequest,
  Order,
  OrderHistory,
  PlaceOrderRequest,
  ProductFilter,
  ProductPage,
  Quote,
  QuoteRequest,
  RegisterRequest,
} from './types';

export function getProducts(filter: ProductFilter, cursor: number | null, signal: AbortSignal): Promise<ProductPage> {
  const query = new URLSearchParams();
  if (filter.categoryId !== null) query.set('category', String(filter.categoryId));
  if (filter.search !== '') query.set('search', filter.search);
  if (cursor !== null) query.set('cursor', String(cursor));

  return apiFetch(query.size === 0 ? '/products' : `/products?${query.toString()}`, { signal });
}

export function getCategories(signal: AbortSignal): Promise<Category[]> {
  return apiFetch('/categories', { signal });
}

export function quoteCart(request: QuoteRequest, signal: AbortSignal): Promise<Quote> {
  return apiFetch('/cart/quote', { method: 'POST', body: request, signal });
}

/** 201 created or 200 replayed: both return the order. */
export function placeOrder(request: PlaceOrderRequest, idempotencyKey: string): Promise<Order> {
  return apiFetch('/orders', { method: 'POST', body: request, headers: { 'Idempotency-Key': idempotencyKey } });
}

export function getOrder(id: string, signal: AbortSignal): Promise<Order> {
  return apiFetch(`/orders/${encodeURIComponent(id)}`, { signal });
}

export function getMyOrders(cursor: string | null, signal: AbortSignal): Promise<OrderHistory> {
  return apiFetch(cursor === null ? '/me/orders' : `/me/orders?cursor=${encodeURIComponent(cursor)}`, { signal });
}

export function getMe(signal: AbortSignal): Promise<AuthResponse> {
  return apiFetch('/auth/me', { signal });
}

export function login(request: LoginRequest): Promise<AuthResponse> {
  return apiFetch('/auth/login', { method: 'POST', body: request });
}

export function register(request: RegisterRequest): Promise<AuthResponse> {
  return apiFetch('/auth/register', { method: 'POST', body: request });
}

export function logout(): Promise<null> {
  return apiFetch('/auth/logout', { method: 'POST', body: {} });
}
