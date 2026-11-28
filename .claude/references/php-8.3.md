# PHP 8.3 — reference facts

Researched 2026-11-27 from php.net release pages and the manual. ✔ = verified there.

## Support status (as of 2026-11)

- ✔ 8.3 is security-only, EOL 2027-12-31. 8.4 is active until 2026-12-31. 8.5 is current.
- We target **8.3 syntax**: it is Laravel 13's floor, so the code runs on every PHP Laravel 13 supports.

## Usable features by version

| Ver | Feature | Example |
|---|---|---|
| 8.1 | Backed enums with methods | `enum Tier: string { case Gold = 'gold'; }` |
| 8.1 | `readonly` properties | `public readonly int $id` |
| 8.1 | First-class callables | `$this->price(...)` |
| 8.1 | `new` in initializers | `__construct(Logger $l = new NullLogger())` |
| 8.1 | `never` return type, `array_is_list` | |
| 8.2 | `readonly class` | `final readonly class Offer { ... }` |
| 8.2 | DNF types, standalone `true`/`false`/`null` | `(A&B)\|null` |
| 8.2 | `#[\SensitiveParameter]` | hides an argument from stack traces |
| 8.3 | Typed class constants | `const string TAG = 'discount.rules';` |
| 8.3 | `#[\Override]` | compile-time check that the parent method exists |
| 8.3 | `json_validate(string): bool` | |
| 8.3 | readonly props re-initialisable in `__clone` | deep-cloning value objects |
| 8.3 | Dynamic class constant fetch | `Foo::{$name}` |

## Not available on 8.3 (8.4+) — never use

Property hooks · asymmetric visibility · `new Foo()->m()` without parens · `array_find`,
`array_find_key`, `array_any`, `array_all` · `mb_trim` family · `#[\Deprecated]` · the
`RoundingMode` enum · `bcround`/`bcfloor`/`bcceil` · `BcMath\Number` · the 8.5 `|>` pipe.

## strict_types

- ✔ Affects calls **made from** the file that declares it. The only implicit coercion left is
  int → float. A wrong scalar type throws `TypeError`.

## Integer math for money

- ✔ `intdiv(a, b)` truncates toward zero. `intdiv(x, 0)` throws `DivisionByZeroError`.
- ✔ `round()` returns float. Don't use it in money paths.
- Half-up integer percentage: `intdiv($agorot * $bp + 5_000, 10_000)` (non-negative inputs).
  Overflow headroom: `PHP_INT_MAX / 10_000 ≈ 9.2e14` agorot, about ₪9.2 trillion per line.
- BCMath works on strings only. Not needed when everything is integer agorot.

## Style

- ✔ PER Coding Style 3.x: header order `<?php` → declare → namespace → use. 4 spaces. Braces on
  their own line for classes and methods, same line for control structures. Trailing comma in
  multi-line lists. Enforced by Pint `per` preset.

Sources: <https://www.php.net/releases/8.3/en.php>, `/8.2/`, `/8.1/`, `/8.4/`,
<https://www.php.net/supported-versions.php>, <https://www.php-fig.org/per/coding-style/>,
manual pages for type declarations, `intdiv`, `round`, BCMath.
