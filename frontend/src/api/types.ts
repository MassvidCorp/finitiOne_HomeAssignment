// Mirrors the wire format in .claude/rules/api-contract.md and docs/architecture.md §5 exactly:
// snake_case, money as integer agorot. Change both sides in the same commit.

export type LoyaltyTier = 'none' | 'silver' | 'gold';
export type OrderStatus = 'placed';
export type SubOrderStatus = 'pending' | 'notified' | 'failed';

export interface VendorRef {
  id: number;
  name: string;
}

/** Another vendor's price: what buying it there would cost, before discounts. */
export interface OfferAlternative {
  vendor: VendorRef;
  unit_price_agorot: number;
  /** (this unit price − the chosen one) × quantity; per unit on a product */
  extra_cost_agorot: number;
}

export interface Product {
  id: number;
  sku: string;
  name: string;
  category: Category;
  /** every vendor that sells it, including those not listed */
  offer_count: number;
  best_offer: { vendor_product_id: number; vendor: VendorRef; price_agorot: number };
  /** Up to three other vendors, cheapest first */
  other_offers: OfferAlternative[];
}

export interface Category {
  id: number;
  name: string;
}

export interface ProductFilter {
  categoryId: number | null;
  search: string;
}

export interface ProductPage {
  products: Product[];
  /** pass back as ?cursor= for the next page; null on the last */
  next_cursor: number | null;
}

export interface Customer {
  id: number;
  name: string;
  loyalty_tier: LoyaltyTier;
}

export interface CartLineInput {
  product_id: number;
  quantity: number;
}

/** The customer comes from the session, never the body. */
export interface QuoteRequest {
  lines: CartLineInput[];
}

export interface PlaceOrderRequest extends QuoteRequest {
  expected_total_agorot: number;
}

export interface AppliedDiscount {
  rule_key: string;
  label: string;
  basis_points: number;
  amount_agorot: number;
}

export interface QuoteLine {
  product_id: number;
  product_name: string;
  category_id: number;
  quantity: number;
  vendor: VendorRef;
  vendor_product_id: number;
  unit_price_agorot: number;
  subtotal_agorot: number;
  discounts: AppliedDiscount[];
  discount_agorot: number;
  total_agorot: number;
  /** vs the next-cheapest vendor, pre-discount */
  savings_agorot: number;
  alternatives: OfferAlternative[];
}

export interface QuoteVendorGroup {
  vendor_id: number;
  vendor_name: string;
  product_ids: number[];
  subtotal_agorot: number;
  discount_agorot: number;
  total_agorot: number;
}

export interface Totals {
  subtotal_agorot: number;
  discount_agorot: number;
  total_agorot: number;
}

export interface Quote {
  currency: 'ILS';
  /** null for a guest, priced at the standard tier */
  customer: Customer | null;
  lines: QuoteLine[];
  vendors: QuoteVendorGroup[];
  totals: Totals & { savings_agorot: number };
}

export interface OrderItem {
  product_id: number;
  product_name: string;
  quantity: number;
  unit_price_agorot: number;
  subtotal_agorot: number;
  discounts: AppliedDiscount[];
  discount_agorot: number;
  total_agorot: number;
  savings_agorot: number;
  /** the other vendors' prices at order time */
  alternatives: OfferAlternative[];
}

export interface SubOrder extends Totals {
  id: string;
  vendor: VendorRef;
  status: SubOrderStatus;
  notified_at: string | null;
  items: OrderItem[];
}

export interface Order extends Totals {
  id: string;
  status: OrderStatus;
  currency: 'ILS';
  customer_id: number;
  created_at: string;
  savings_agorot: number;
  sub_orders: SubOrder[];
}

export interface OrderSummary extends Totals {
  id: string;
  created_at: string;
  savings_agorot: number;
  vendor_count: number;
  pending_count: number;
  failed_count: number;
  items: { product_name: string; quantity: number }[];
}

export interface OrderHistory {
  orders: OrderSummary[];
  /** pass back as ?cursor= for the next page; null on the last */
  next_cursor: string | null;
  /** lifetime totals, on the first page only */
  summary: { orders_count: number; spent_agorot: number; discount_agorot: number; savings_agorot: number } | null;
}

/** Every /auth response */
export interface AuthResponse {
  customer: Customer | null;
}

export interface RegisterRequest {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
}

export interface LoginRequest {
  email: string;
  password: string;
}

export type ErrorCode =
  | 'VALIDATION_FAILED'
  | 'PRODUCT_UNAVAILABLE'
  | 'PRICE_CHANGED'
  | 'CUSTOMER_NOT_FOUND'
  | 'UNAUTHENTICATED'
  | 'INVALID_CREDENTIALS'
  | 'EMAIL_TAKEN'
  | 'TOO_MANY_LOGIN_ATTEMPTS'
  | 'SESSION_REQUIRED'
  | 'CSRF_TOKEN_MISMATCH'
  | 'ORDER_NOT_FOUND'
  | 'IDEMPOTENCY_KEY_REUSED'
  | 'UNAUTHENTICATED_CLIENT'
  | 'UNSUPPORTED_MEDIA_TYPE'
  | 'NOT_ACCEPTABLE'
  | 'MALFORMED_JSON'
  | 'IDEMPOTENCY_KEY_REQUIRED'
  | 'NOT_FOUND'
  | 'METHOD_NOT_ALLOWED'
  | 'TOO_MANY_REQUESTS'
  | 'HTTP_ERROR'
  | 'INTERNAL_ERROR';

export interface ErrorEnvelope {
  error: { code: ErrorCode; message: string; details?: Record<string, unknown> };
  request_id: string;
}
