# Requirements

**Multi-Vendor Order Processing with Dynamic Pricing Engine**

An e-commerce system with multiple vendors. Each product can be listed by different vendors at
different prices. When a customer places an order containing multiple products from multiple
vendors, the system must:

1. Calculate the best (lowest) price per product from available vendors.
2. Group products by vendor and create sub-orders for each vendor.
3. Dispatch a queued job for each sub-order to notify the vendor (simulate via log).
4. Bonus — apply a dynamic discount rule engine based on quantity thresholds and product category.

## Backend — Laravel — acceptance checklist

Each item points to where it is implemented and tested.

- [x] Accept a cart input.
  → `POST /api/cart/quote`, `POST /api/orders` → `CartRequest`, `CartQuoteController`, `CheckoutController`
- [x] Identify the lowest price for each product.
  → `app/Pricing/LowestPriceStrategy.php` (bound to `OfferSelectionStrategyInterface`) · `LowestPriceStrategyTest::test_cheapest_vendor_wins`
- [x] Apply discount rules dynamically.
  → `PricingService` runs every rule in the `DiscountRuleInterface::TAG` container tag
- [x] Create one main order and multiple sub-orders grouped by vendor.
  → `OrderService::place`, one transaction · `PlaceOrderTest::test_a_three_vendor_cart_becomes_one_order_with_three_sub_orders`
- [x] Dispatch `NotifyVendorJob` for each vendor sub-order.
  → `app/Jobs/NotifyVendorJob.php`, dispatched after commit · `QueueTest::test_one_notify_job_per_sub_order_carrying_its_snapshot`
- [x] Log the simulated vendor notification to `storage/logs/laravel.log`.
  → `app/Notifiers/LogVendorNotifier.php` (`vendor.notified` line) · `docker compose exec app smoke`
- [x] Bind the discount rules and resolve them dynamically.
  → `app/Providers/PricingServiceProvider.php`: `tag([...])` + `giveTagged(...)`

## Frontend — acceptance checklist

- [x] Display available products.
  → `frontend/src/features/catalog/`
- [x] Add products to a cart and manage quantities.
  → `frontend/src/features/cart/` (`cartReducer`, `CartPanel`)
- [x] Display the selected vendor/price and applicable discounts.
  → `ProductCard`, `CartPanel`, `DiscountList` (live server quote)
- [x] Review the order before submitting.
  → `frontend/src/features/checkout/ReviewPage.tsx`
- [x] Submit the order through the Laravel API.
  → `usePlaceOrder` → `POST /api/orders` with an `Idempotency-Key`
- [x] Display the created order and its vendor sub-orders.
  → `OrderDonePage`, `OrderPage` + `SubOrderCard`; `useOrder` polls until every vendor is notified
- [x] Clean structure, API integration, usability, loading/error states. Not production-level.
  → feature folders, one typed API client, skeletons, `ErrorBanner` with retry

## Bonus

- [x] Tests: vendor grouping, lowest-price selection, discount application, job dispatching.
  → `PricingServiceTest::test_two_vendors_lines_land_in_one_group_each`, `LowestPriceStrategyTest`, `tests/Unit/Discounts/*`, `QueueTest`, `NotifyVendorJobTest` (202 backend tests in total)
- [x] `DiscountRuleInterface` with at least `CategoryDiscountRule` and `LoyaltyCustomerDiscountRule`.
  → `app/Contracts/DiscountRuleInterface.php`; `app/Discounts/` also has `QuantityThresholdRule`
- [x] Rules resolved dynamically — new rules added without significantly changing order processing.
  → `tests/Feature/Extensibility/CustomRuleTest.php` adds a rule with no change to pricing or order code; skill `new-discount-rule`

"Use standard Laravel and frontend best practices."
