# Frontend — React 19.2 + TypeScript + Vite + TanStack Query v5

The UI is deliberately small; the code quality bar is not. Sources:
`references/react-19-tanstack.md`.

## Structure

```
frontend/src/
  api/          client.ts (fetch wrapper: base URL, headers, error envelope → ApiError), types.ts (mirrors rules/api-contract.md), endpoints.ts
  features/
    catalog/    CatalogPage, ProductCard, useCatalogFilters, useProducts
    auth/       useMe, useAuthActions (login/register/logout), RequireAuth (+ safeNext), LoginPage, RegisterPage, AuthLayout, Field, UserMenu
    cart/       cartReducer.ts, CartContext (useCart), CartProvider, CartPanel, useQuote
    checkout/   ReviewPage, usePlaceOrder
    orders/     MyOrdersPage, useMyOrders, OrderDonePage, OrderPage, SubOrderCard, useOrder
  components/   Money, Totals, DiscountList, PriceCompare, SavingsNote, Spinner, ErrorBanner, EmptyState, Icon, Avatar, CheckoutSteps  (dumb, reusable)
  lib/          format.ts (Intl ILS formatting), useDebouncedValue.ts
```

Feature folders own their components, hooks and types. `components/` holds only presentational
pieces with no data fetching.

## Server state = TanStack Query. Client state = the cart reducer. Nothing else.

| Data | Where | Key / config |
|---|---|---|
| products | `useInfiniteQuery` | `['products', { categoryId, search }]`, cursor = `next_cursor`, `staleTime: 5 * 60_000`. The server filters: never load everything and filter it here |
| catalog filters | URL (`useSearchParams`) | `?category=&search=`, read during render by `useCatalogFilters`. Typing writes with `replace` after 300 ms, a category change and Clear push. The typed text is a draft tied to one history entry (`location.state`) |
| categories | `useQuery` | `['categories']`, `staleTime: 60 * 60_000` |
| signed-in customer | `useQuery` | `['me']`, `staleTime: Infinity`; written by sign-in/up/out, which also drop `quote`, `order`, `my-orders` |
| quote | `useQuery` | `['quote', me.id, normalizedLines]`, `placeholderData: keepPreviousData`, `staleTime: 60_000` (cart → review is one request; placing re-prices), `enabled: lines.length > 0 && me resolved` |
| my orders | `useInfiniteQuery` | `['my-orders']`, cursor = `next_cursor` |
| order | `useQuery` | `['order', id]`, seeded by `setQueryData` after placing; polls while a vendor is pending, then `staleTime: Infinity` |
| place order | `useMutation` | `onSuccess` → `setQueryData(['order', id])` → navigate to `/orders/:id/done` |
| cart | `useReducer` + context, persisted to `localStorage` | `{ lines }` only: the customer is the session's, so the cart survives signing in |

## Auth

- The session cookie is httpOnly; the SPA never stores a token. `api/client.ts` sends
  `credentials: 'include'` and echoes the `XSRF-TOKEN` cookie as `X-XSRF-TOKEN` on writes.
- Private routes are wrapped in `<RequireAuth>`, which sends a guest to `/login?next=<path>`.
  Every `next` passes through `safeNext()` (same-app paths only: no open redirect).
- Guests can browse and see a priced cart; the review page swaps "Place order" for a sign-in link.
- Sign-out navigates away **with `flushSync`** before clearing `['me']`. That needs
  `RouterProvider` from `react-router/dom` (app and tests), or the option is silently ignored.

- **Retries live once**, in `api/queryClient.ts`: a 5xx up to twice, a 4xx never. `api/apiCalls.test.tsx`
  fails if a request repeats.
- **Query keys contain every input** of the query function. `normalizedLines` is sorted by
  product id, so `[A,B]` and `[B,A]` share a cache entry.
- **Pass `signal` to fetch** in every `queryFn`. Superseded quote requests are cancelled, not raced.
- **Debounce quantity edits** (~300 ms) before they change the quote key. That's one request per
  pause, not one per click.
- `placeholderData: prev` keeps the last quote on screen while the new one loads, with no flicker.
- The **Idempotency-Key** is created once when the user presses Submit (`crypto.randomUUID()`),
  kept in state, and reused if they retry after an error.

## React rules

- **Derive, don't sync.** If it can be computed from props/state during render, compute it.
  Effects only sync with external systems (here: `localStorage`). No `useEffect` to fetch,
  derive, or relay events.
- **React Compiler is on**: `babel({ presets: [reactCompilerPreset()] })` from `@rolldown/plugin-babel`
  in `vite.config.ts` (`babel-plugin-react-compiler` 1.0, the stable Babel path).
  Don't add `useMemo` / `useCallback` / `memo` by reflex. Add them only with a measured reason.
- Handle user actions in event handlers, not Effects watching state.
- Reset a component's state with `key`, not an Effect.
- Every data view renders four states explicitly: **loading, error (with retry), empty, data**.
- With `keepPreviousData`, show an empty state only when `!isPlaceholderData`. Test it with a delayed response and check the screen before it arrives; `findBy*` alone skips that moment.
- Never compute prices or discounts on the client. Show what the quote endpoint returns.

## TypeScript

`tsconfig`: `strict`, `noUncheckedIndexedAccess`, `exactOptionalPropertyTypes`,
`verbatimModuleSyntax`. No `any`. Use `unknown` at the boundary, narrowed by the API client.
`api/types.ts` keeps the wire's snake_case names, so there is no mapping layer to drift. Money is
`number` agorot (`unit_price_agorot`) and is formatted only in `<Money>`.

## UX

- English UI with `Intl` ILS formatting; RTL-safe
  CSS (logical properties `margin-inline-start`) costs nothing, so use it.
- Show the chosen vendor and the per-line discount breakdown from the quote.
- Disable Submit while the mutation is pending. Show the API's error `message` on failure.

## Styling

- One stylesheet, `src/styles.css`, built on the tokens in its `:root` (gray scale, `--accent`,
  `--success`/`--warning`/`--danger` with `-soft` tints, radii, shadows). Use a token, never a raw hex,
  outside the token block and the avatar/product tint classes.
- BEM-style class names (`block__element--modifier`). Logical properties only (`inline-size`,
  `margin-inline-start`, `inset-block-start`), so the layout survives `dir="rtl"`.
- Font: Inter, self-hosted via `@fontsource-variable/inter` (imported in `main.tsx`), no external
  font request. Amounts use `font-variant-numeric: tabular-nums` (the `.money` class).
- Icons: `<Icon name="…" />` from `components/Icon.tsx`, inline SVG paths, always `aria-hidden`.
  Add a path there instead of pulling in an icon library.
- Decorative changes must not touch accessible names the tests rely on (product headings, vendor
  headings, stepper `aria-label`s, the single `role="alert"`).

## Env + Docker

- `VITE_API_URL` and `VITE_API_KEY` only. Everything `VITE_` is public, so nothing secret goes there.
- The dev server runs in a container: `server.host: true`, `strictPort: true`, and a proxy for
  `/api` to the nginx container so the browser never hits CORS in dev.

## Lint

`eslint.config.js`: `eslint-plugin-react-hooks` v7 `configs.flat['recommended-latest']` (includes the
compiler rules) + `typescript-eslint` `strictTypeChecked`. `npm run typecheck` (`tsc -b`) must
pass. Plain `tsc --noEmit` checks nothing here, because the root `tsconfig.json` only holds
project references.
