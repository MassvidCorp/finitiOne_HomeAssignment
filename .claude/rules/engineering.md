# Engineering principles — how to work in this repo

## Simple first

- Choose the smallest design that meets the requirements and the budgets in `performance.md`.
  Any file should be understandable in one read.
- Add an abstraction when a second use appears or the requirements name a swap point. Not before.
- Delete dead code. No commented-out blocks, no unused params, no "for later" flags.

## Scope

- `docs/requirements.md` plus `docs/architecture.md` is the scope. An idea outside it goes in
  `docs/decisions.md` under "Considered, not built", with one line of why.
- A bug fix doesn't license nearby refactors. Make a separate commit, or don't do it.

## Correctness before cleverness

- Every cache has an invalidation owner (`performance.md` §3) before it's merged.
- Every money computation goes through `Money` (`money.md`).
- Every write path that can be retried is idempotent (`api-contract.md`).

## Evidence

- "It works" means you ran it: the test output, the curl response, the log line. Paste the evidence.
- A suspected bug is a hypothesis until reproduced. Reproduce it, then fix it.
- When a reference fact is marked ⚠ verify-on-scaffold, verify it before relying on it, then flip
  the mark in the reference file.

## Decisions

Every non-obvious choice gets a line in `docs/decisions.md` (date, choice, alternative, why).
The README links to it, so the reasoning behind the design stays discoverable.

## Commits

Conventional commits (`feat(pricing): ...`, `test(orders): ...`). One logical change per commit.
Docs and rules updates go in the same commit as the code that changed them.
