Status: READY

## Approach
A new hook, `useCatalogFilters`, reads `{ categoryId, search }` from `useSearchParams` during render. The URL is the only source of filters. The only local state is the **text being typed**, which belongs to one history entry:

```ts
const entry = ownEntry(location.state) ?? location.key;            // location.state narrowed from unknown
const [draft, setDraft] = useState<{ entry: string; text: string } | null>(null);
const searchText = draft?.entry === entry ? draft.text : filter.search;
```

- **Typing** sets the draft and restarts a 300 ms timer (`useRef`) in the handler. The timer writes the URL with `{ replace: true, state: { catalogEntry: entry } }`. `location.key` changes even on a replace, so this state keeps `entry` the same and the typed text stays, including a trailing space ("usb " before "c").
- **Category and Clear** push with no state. Like back/forward and links to `/`, they change `entry`, so the box shows the URL's search again. No state is copied.
- **Every write** goes through one `write(next, options)`. It clears the timer, copies the current params with `new URLSearchParams(params)` (unrelated params survive) and sets or deletes `category` and `search`. A category change includes the draft: `search: normalizeSearch(searchText)`. Otherwise it would lose pending text, or the old timer's stale params would undo the category. (The callback form of `setSearchParams` also uses the params from its render; checked in 8.5.3.)
- **Every write passes `preventScrollReset: true`**. Otherwise `ScrollRestoration` in `AppLayout` scrolls to the top on each one.
- **One Effect, cleanup only**: `useEffect(() => () => { clearTimeout(timer.current); }, [entry])`. It stops a pending write after unmount or a move to another entry. It copies no state. If lint rejects `entry` as an extra dependency, store `{ entry, id }` in the ref and clear it only when its `entry` matches the Effect's. Don't disable the rule.

Rejected:
- **Copying the URL to state when it changes** (in an Effect or during render): the router updates in a transition, so a late URL update can overwrite newer typing. It also breaks "derive, don't sync".
- **`key={search}` on the input**: it loses focus after each debounce.
- **A URL write per keystroke**: the input would depend on router transitions, and AC2 wants a debounced URL.

## Files
- `frontend/src/features/catalog/useCatalogFilters.ts`: new. The hook, `parseCategory`, `normalizeSearch`, `MAX_SEARCH_LENGTH = 100` (the API's limit) and `SEARCH_DELAY_MS`.
- `frontend/src/features/catalog/CatalogPage.tsx`: use the hook instead of `useState` and `useDebouncedValue`. No markup or accessible-name changes.
- `frontend/src/features/catalog/CatalogPage.test.tsx`: the tests below. Existing tests stay as they are.
- `.claude/rules/react.md`: add the hook to the structure list, and a "catalog filters" row (URL; push/replace) to the state table.
- `.claude/context/dependency-map.md`: §10: add the hook to the `/` row, and the URL filters and typing draft to the last paragraph, which says nothing else holds client state.
- `docs/architecture.md`: §9: add the hook to the `catalog/` line, and the URL filters to the `/` row.
- `docs/decisions.md`: add row 43 after row 42: filters in the URL; typing replaces, category and Clear push; the draft belongs to a history entry. Alternative: local state, or state synced with the URL. Why: shareable links and working back/forward, without losing typed text.

Unchanged: `useProducts`, `api/*`, and `useDebouncedValue` (still used by `useCartRequest`).

## Steps
1. **Write the tests** below. Run `make test-frontend` and record which new tests fail. T4's invalid-category cases and T7 may already pass, because today's page ignores the URL; they guard the new code. (AC8)
2. **Write `useCatalogFilters.ts`.** (AC1–AC7)
   - `parseCategory(string | null): number | null`: must match `/^[1-9]\d*$/` and pass `Number.isSafeInteger`; otherwise `null`.
   - `normalizeSearch(string)`: `value.trim().slice(0, MAX_SEARCH_LENGTH).trim()`. Use it for URL reads and all search writes. An empty result removes the param.
   - Don't rewrite an invalid URL on load. Ignore or trim its values; the next write cleans them up.
   - Return `{ filter, searchText, setCategory, setSearchText, clear }`. `filter` holds only `categoryId` and `search`.
   - Narrow `location.state` in `ownEntry(state: unknown): string | null`, with no `any` or cast. No `useMemo`/`useCallback`.
3. **Connect `CatalogPage`.** Call `useProducts(filter)` and derive `isFiltered` from `filter`. The select uses `filter.categoryId ?? ''`, and the input uses `searchText` and `maxLength={MAX_SEARCH_LENGTH}`. Handlers call the hook, and Clear calls `clear()`. Check: `make test-frontend`, including the unchanged test `asks the server to filter, with one request for a typed word`. (AC1–AC8)
4. **Update the four docs** in Files. Check: the map's `/` row matches the imports.
5. **Run `make lint` and `make test-frontend`** and record the real output. Don't suppress lint errors.

## Tests
All go in `CatalogPage.test.tsx` and use `renderApp` (the real routes and providers, AC8). Check the URL with `router.state.location`, and record `/products` query strings with MSW as the existing filter test does. Wrap `router.navigate(±1)` in `act`, then use `waitFor`. Use real timers. The category fixtures are 2 (Books) and 1 (Electronics), so use 2 instead of AC3's example 3.

- **T1 (AC3, AC7)**: open `/?category=2&search=clean` → once the options load, the select is `2` and the input is `clean`. The only request is `?category=2&search=clean`, and the query cache has `['products', { categoryId: 2, search: 'clean' }]`.
- **T2 (AC1, AC2, AC6)**: from `/`, choose Books → `?category=2`. Type `cle`; the box shows it immediately. Wait for the URL, type `an`, and wait for `?category=2&search=clean`. **One** back → empty URL, select and input (proves replace). Forward → both filters return. Clear the input → `?category=2`. Choose All categories → empty URL.
- **T3 (AC2)**: type `usb `, wait for `?search=usb`, and check the box still holds `usb ` and has focus. Type `c` → the box shows `usb c`, and the URL becomes `?search=usb+c`.
- **T4 (AC4)**: `it.each` over categories `abc`, `0`, `-1`, `1.5` and `99999999999999999999` → the request has no `category`. A 101-character search → the request and input have 100. A spaces-only search → no `search`.
- **T5 (AC5)**: return an empty page for filtered requests. Open `/?category=2&search=zzz` and click Clear filters → empty URL, select and input, and products shown.
- **T6 (AC1, AC2)**: type `clean` and choose Books without waiting → the URL settles on `?category=2&search=clean`, and so does the last request. Wait over 300 ms and check both again.
- **T7 (AC2, guard)**: from `/?category=2`, type `clean` and click "Marketplace home" right away. Wait over 300 ms → the URL and input are empty. Repeat with the cart link → the location stays `/review` with no query.

Browser checks for QA:
- AC3: reload a filtered URL, and open it in a new tab.
- AC6: type with pauses, then use back/forward. There is no entry per keystroke, and the box always matches the URL.
- Scroll down a little and change each filter: the page must not jump to the top, and the select or input keeps focus.

## Out of scope
- Backend, API contract, fixtures and query budgets.
- Keeping filters on links to `/` from the header, other pages or sign-in. They still open the unfiltered catalog.
- Putting the paging cursor ("Show more products") in the URL.
- A valid id for a category that doesn't exist: it is sent, as AC4 allows. If nothing matches, the existing empty state offers Clear filters.
