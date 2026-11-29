Status: READY

## Task
Keep the catalog filters (category and search text) in the URL query string, so a filtered view survives reload, can be shared, and works with back/forward. Frontend only.

## Acceptance criteria
AC1: Choosing a category sets `?category=<id>` in the URL. Choosing "All categories" removes it.
AC2: Typing in search sets `?search=<text>` (after the 300 ms debounce, or immediately in the box and debounced in the URL). Clearing it removes the param.
AC3: Opening `/?category=3&search=abc` shows the select and the input pre-filled and requests products with those filters.
AC4: Invalid values (non-numeric or non-positive category, search over 100 chars) are ignored or trimmed, never sent to the API as is.
AC5: "Clear filters" empties both params.
AC6: Typing replaces the history entry (no entry per keystroke). A category change may push one.
AC7: The query key and the request still contain every filter (`['products', {categoryId, search}]`); no client-side filtering.
AC8: A test covers URL -> filters and filters -> URL, using the real routes and providers (`src/test/render.tsx`).

## Relevant code
- `frontend/src/features/catalog/CatalogPage.tsx:15-17`: filters are local `useState` (`categoryId`, `searchText`); `:17` debounces the search; `:41`, `:56`, `:73` are the setters to redirect to URL params. `:22` `isFiltered` derives from them.
- `frontend/src/features/catalog/useProducts.ts:6-14`: takes `ProductFilter`, keys on it. Needs no change.
- `frontend/src/api/types.ts`: `ProductFilter` type (`categoryId`, `search`). Not opened.
- `frontend/src/lib/useDebouncedValue.ts`: existing debounce.
- Map: `/` route = `CatalogPage`, uses `useProducts`, `useCategories` (`ctx find CatalogPage`).

## Constraints
- `rules/react.md`: derive, don't sync. Read the filters from the URL during render with no `useEffect` to copy URL to state. Handle changes in event handlers. React Compiler is on, so no reflex memoisation.
- `rules/react.md`: strict TS (`noUncheckedIndexedAccess`, `exactOptionalPropertyTypes`, no `any`), logical CSS only. Four states stay as they are.
- The router is `react-router` (`RouterProvider` from `react-router/dom`), so use `useSearchParams` from `react-router`.
- The search box needs local text state for typing, with the debounced value written to the URL. Avoid a state-to-URL effect: write in the `onChange` handler with a timer, or keep the local state and an event-driven update.
- `rules/testing.md`: Vitest + Testing Library + MSW, `onUnhandledFrame: 'error'`. Recorded fixtures are unchanged, because the API contract is untouched.
- Backend, API contract and query budgets are untouched. `docs/decisions.md` needs a line only if a non-obvious choice (push vs replace) is made.
- Not verified, because shell access was restricted: the existing catalog tests and whether `useSearchParams` is already used. The planner should read `frontend/src/test/` and `frontend/src/api/types.ts`.

## Questions
None
