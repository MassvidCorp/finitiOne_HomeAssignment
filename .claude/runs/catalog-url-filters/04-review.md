Status: PASS
Code: b3e41d08ae0d2d2f795a4b1c12dce27b71c4a3a7

"Would fail without the change" is judged by reading the tests. I can't revert code to run it.

## Acceptance criteria
- AC1: met. `writes filters to the URL…` sets `?category=2`, then All categories removes it.
- AC2: met. The same test covers the debounced write and clearing the box. `keeps what is typed…` covers immediate text, a trailing space and focus. `keeps pending text when the category changes` and the two `drops…` tests cover pending or unapplied text.
- AC3: met. `opens with the filters from the URL`: select, input, exactly one filtered request. Reload and new tab are for QA.
- AC4: met. `ignores the category %s` (5 cases), `limits and trims the search`, `ignores a search of spaces only`. Limits match `ListProductsRequest.php:15-16`. The category and spaces-only cases would also pass on the old page, which ignored the URL; they guard the new parsing.
- AC5: met. `clears both filters from the empty state`, and `shows loading, not an empty catalog…` for what shows while the list loads.
- AC6: met. After two debounced writes, one Back returns to the empty URL. Real browser history is for QA.
- AC7: met. The test checks the query key and request. `useProducts.ts` is unchanged, with no client-side filtering.
- AC8: met. Both directions go through `renderApp`.

For QA, no automated test: scroll position on filter changes (`preventScrollReset`). Also untested: that Clear pushes an entry, despite the title `…category and clear push`. The code does push (`useCatalogFilters.ts:78`), and no AC requires it, so it isn't a finding.

## Findings
None.

The previous round's finding (empty state shown while loading) is fixed at `CatalogPage.tsx:56`. Its test holds the unfiltered response back and requires the loading state before release, so without the fix it would time out.

Suspicions checked and not reported:
- **Stale timer undoing a category change or Clear:** every write clears the timer first, and the Effect cleanup clears it on an entry change or unmount. The tests wait 400 ms after a category change and after leaving the page; Clear with a pending timer was only read.
- **Timer firing between a navigation and React's commit:** not reproduced. `routes.tsx` has no loaders or lazy routes to lengthen that gap. The tests don't target this exact moment, so it isn't proven impossible.
- **Two history entries sharing a draft:** only the debounced replace sets `catalogEntry`. `AppLayout` links and `RequireAuth` pass no state, and `AppLayout` has no hash links. I didn't read every other link. Leaving an entry drops its draft (`drops an unapplied draft…`).
- **Error hidden by the new loading condition:** it needs `isPlaceholderData`. By TanStack Query's semantics (not re-read in its source this round), placeholders apply only while a query is pending, so a failed query still reaches `ErrorBanner`. No test covers an error after an empty placeholder.

## Checks run
- `npx vitest run src/features/catalog/CatalogPage.test.tsx` → 22 passed (run twice)
- `npx vitest run` → 8 files, 50 tests passed
- `npm run lint` → no problems reported
- `npm run typecheck` → no errors reported
- `.claude/tools/ctx check` → "the map matches the code"
- `php artisan test --testsuite=Architecture` → 36 passed (53 assertions)
- Not run: the other backend suites, Pint and PHPStan (no backend code in this diff).
- One chained read-only shell command (`cat`, `ls`, `grep`) was blocked by the role guard. I used Read on individual files instead.

## Lessons
None. The previous round's lesson is already in `rules/react.md`.
