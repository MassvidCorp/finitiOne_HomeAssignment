Status: DONE

## Changes
- `frontend/src/features/catalog/CatalogPage.tsx`: show the loading state when the data is placeholder and empty (finding 1).
- `frontend/src/features/catalog/CatalogPage.test.tsx`: new test holds back the unfiltered response after Clear and checks the loading status shows, not "No products are available".
- `.claude/rules/react.md`: one bullet under "React rules" with the review's lesson (empty state only when `!isPlaceholderData`; test with a delayed response). Added at the coordinator's request.
## Checks run
- `npx vitest run src/features/catalog/CatalogPage.test.tsx` → 22 passed
- `npm run lint` → no output (clean)
- `npm run typecheck` → no errors
- Not run: the new test against the old code. No checks were run for the rules edit (docs only).
