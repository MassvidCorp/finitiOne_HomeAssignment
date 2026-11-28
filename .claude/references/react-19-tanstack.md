# React 19.2 · React Compiler 1.0 · TanStack Query v5 · Vite · TS — reference facts

Researched 2026-11-27 from react.dev, tanstack.com, vite.dev, typescriptlang.org. ✔ = read there.

## Versions

Installed 2026-11-28 (`frontend/package.json`): react / react-dom **19.2.9**, @tanstack/react-query
5.108.4, react-router 8.5.3, vite 8.4.0, @vitejs/plugin-react 6.3.0, @rolldown/plugin-babel 0.3.2,
babel-plugin-react-compiler 1.0.0, **typescript 6.0.3**, eslint 10.16, typescript-eslint 8.74,
eslint-plugin-react-hooks 7.1.1, vitest 5.1.2, jsdom 31, msw 3.0.8.

- ✔ `create-vite` now scaffolds React 19.3, TypeScript 7 and oxlint. React is pinned to `~19.2.9`
  (the stack table says 19.2). TypeScript is pinned to `~6.0.3`, because typescript-eslint 8.74
  supports `typescript >=4.8.4 <6.1.0`. The lint stack is ESLint, not oxlint.
- ✔ The compiler is active: a production build contains `memo_cache_sentinel`.

- ✔ React 19.2 (2025-10-01). Use the latest 19.2.x patch (≥ 19.2.3 for a security fix).
- ✔ React Compiler 1.0 stable (2025-10-07).
- ✔ The Vite docs show v8.x. TanStack Query v5.

## React Compiler + Vite

```js
// vite.config.ts  (@vitejs/plugin-react >= 6)
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import babel from '@rolldown/plugin-babel';
export default defineConfig({ plugins: [react(), babel({ presets: [reactCompilerPreset()] })] });
```

- ✔ The compiler must run first in the Babel pipeline. Opt a component out with `"use no memo"`.
- ✔ For new code, rely on the compiler for memoization. Keep manual memo only where needed
  (for example, effect dependencies).
- ✔ Lint: `eslint-plugin-react-hooks` **v7** flat config, `configs.flat['recommended-latest']` (17 rules,
  including the compiler rules `set-state-in-render`, `set-state-in-effect`, `refs`, `purity`,
  `immutability`).
- ✔ `@vitejs/plugin-react` 6 also has an experimental Rust compiler (`react({ compiler: true })`).
  It's not used here: the Babel preset is the stable path.

## MSW 3 (✔ 2026-11-28, node_modules)

- Same `http` / `HttpResponse` / `setupServer` API as v2.
- `listen({ onUnhandledRequest })` became `listen({ onUnhandledFrame })`. The old key is a type
  error, and at runtime it was silently ignored, which let unmocked requests pass with a warning.
- Node's fetch needs absolute URLs: tests set `VITE_API_URL=http://api.test/api` (`vite.config.ts` → `test.env`).

## You might not need an Effect (✔ react.dev)

| Situation | Do this instead |
|---|---|
| Value derived from props/state | compute it in render |
| Expensive pure computation | `useMemo` (or let the compiler do it) |
| Respond to a user action | the event handler |
| Reset state when a prop changes | `key={id}` |
| Notify the parent | call `onChange` in the same handler |
| Subscribe to an external store | `useSyncExternalStore` |
| Fetch data | a query library (TanStack Query) |

Effects are for synchronizing with something outside React because the component is shown.

## React 19 / 19.2 APIs (✔)

- `useActionState`, `useOptimistic`, `useFormStatus`, `<form action={fn}>`, `use(promise|context)`.
- `ref` as a prop (no `forwardRef`). `<Context value>` replaces `.Provider`.
- 19.2: `<Activity mode="visible|hidden">` keeps state while hidden. `useEffectEvent` gives
  non-reactive logic inside an Effect (never put it in deps).

## TanStack Query v5 (✔)

- Default `staleTime: 0`. Refetches on mount/focus/reconnect. `gcTime` 5 min. 3 retries with backoff.
- Query keys: arrays, JSON-serializable, containing every queryFn input. Object key order doesn't
  matter; array order does.
- Cancellation: use `queryFn: ({ signal }) => fetch(url, { signal })`. Without consuming the signal
  nothing is cancelled.
- `placeholderData: (previousData) => previousData` keeps old data while a new key loads
  (`isPlaceholderData` is true).
- Mutations: no retry by default. `onMutate → onError|onSuccess → onSettled`. Callbacks on
  `useMutation` always run; callbacks on `mutate()` only if still mounted.
- Render optimization: tracked properties. Avoid `...rest` destructuring of the query result.

## Vite (✔)

- Only `VITE_*` env vars reach the client, and all of them are public. Type them in `src/vite-env.d.ts`.
- Docker: `server.host: true` (0.0.0.0), `strictPort: true`. `watch.usePolling` is needed only on
  WSL2/Windows mounts, not on a native Linux host.
- `server.proxy: { '/api': { target: 'http://nginx', changeOrigin: true } }`.

## TypeScript (✔)

`strict` · `noUncheckedIndexedAccess` (index reads include `| undefined`) ·
`exactOptionalPropertyTypes` (absent ≠ `undefined`) · `verbatimModuleSyntax` (explicit
`import type`).

Sources: <https://react.dev/learn/you-might-not-need-an-effect>,
<https://react.dev/learn/react-compiler/installation>, <https://react.dev/blog/2025/10/07/react-compiler-1>,
<https://react.dev/blog/2025/10/01/react-19-2>, <https://react.dev/blog/2024/12/05/react-19>,
<https://react.dev/reference/rules>, <https://tanstack.com/query/latest/docs/framework/react/guides/important-defaults>
(+ query-keys, mutations, query-cancellation, placeholder-query-data, render-optimizations),
<https://vite.dev/guide/env-and-mode>, <https://vite.dev/config/server-options>,
<https://www.typescriptlang.org/tsconfig/>.
