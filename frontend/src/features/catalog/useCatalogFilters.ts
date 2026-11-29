import { useEffect, useRef, useState } from 'react';
import type { NavigateOptions } from 'react-router';
import { useLocation, useSearchParams } from 'react-router';
import type { ProductFilter } from '../../api/types';

export const MAX_SEARCH_LENGTH = 100;
export const SEARCH_DELAY_MS = 300;

/** A positive safe integer, or null: anything else is ignored rather than sent to the API. */
export function parseCategory(value: string | null): number | null {
  if (value === null || !/^[1-9]\d*$/.test(value)) return null;
  const id = Number(value);
  return Number.isSafeInteger(id) ? id : null;
}

export function normalizeSearch(value: string): string {
  return value.trim().slice(0, MAX_SEARCH_LENGTH).trim();
}

/** The history entry a debounced search write belongs to, carried in `location.state`. */
function ownEntry(state: unknown): string | null {
  if (typeof state === 'object' && state !== null && 'catalogEntry' in state && typeof state.catalogEntry === 'string') {
    return state.catalogEntry;
  }
  return null;
}

/**
 * The catalog's filters live in the URL. The only local state is the text being typed, which
 * belongs to one history entry: typing replaces that entry, a category change or Clear pushes a new one.
 */
export function useCatalogFilters() {
  const [params, setSearchParams] = useSearchParams();
  const location = useLocation();
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  const filter: ProductFilter = {
    categoryId: parseCategory(params.get('category')),
    search: normalizeSearch(params.get('search') ?? ''),
  };

  const entry = ownEntry(location.state) ?? location.key;
  const [draft, setDraft] = useState<{ entry: string; text: string } | null>(null);
  // A draft belongs to one entry: leaving it (link, back/forward, push) discards it, during render.
  if (draft !== null && draft.entry !== entry) setDraft(null);
  const searchText = draft?.entry === entry ? draft.text : filter.search;

  useEffect(
    () => () => {
      clearTimeout(timer.current);
    },
    [entry],
  );

  function write(next: ProductFilter, options: NavigateOptions) {
    clearTimeout(timer.current);
    const nextParams = new URLSearchParams(params);
    if (next.categoryId === null) nextParams.delete('category');
    else nextParams.set('category', String(next.categoryId));
    if (next.search === '') nextParams.delete('search');
    else nextParams.set('search', next.search);
    setSearchParams(nextParams, { ...options, preventScrollReset: true });
  }

  function setCategory(categoryId: number | null) {
    write({ categoryId, search: normalizeSearch(searchText) }, {});
  }

  function setSearchText(text: string) {
    setDraft({ entry, text });
    clearTimeout(timer.current);
    timer.current = setTimeout(() => {
      write({ categoryId: filter.categoryId, search: normalizeSearch(text) }, { replace: true, state: { catalogEntry: entry } });
    }, SEARCH_DELAY_MS);
  }

  function clear() {
    write({ categoryId: null, search: '' }, {});
  }

  return { filter, searchText, setCategory, setSearchText, clear };
}
