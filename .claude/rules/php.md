# PHP 8.3 rules

Target runtime is PHP 8.3. The code must run on 8.3, so 8.4+ syntax is banned even when the
container happens to run newer. Sources: `references/php-8.3.md`.

## Every file

```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\Quote;
```

- Order: `<?php`, blank line, `declare`, blank line, `namespace`, blank line, `use` imports.
  Imports never start with `\`. No closing `?>`.
- Style is **PER Coding Style** and is enforced by Laravel Pint (`pint.json` preset `per`). Don't
  hand-format; run `make lint`.

## Classes

- `final` by default. Remove `final` only for a class designed to be extended (abstract bases).
- Value objects and DTOs are `final readonly class` with constructor promotion.
- Declare visibility on every method, property and constant. One property per statement.
- Type every parameter, property and return. `mixed` only at true boundaries (decoded JSON).
- Use typed class constants (8.3): `public const string TAG = 'discount.rules';`.
- Mark every interface or parent implementation with `#[\Override]` (8.3). It fails at compile
  time if the parent method disappears.
- Mark secrets in signatures with `#[\SensitiveParameter]` (the API key in middleware).

## Enums over strings

Fixed sets are backed enums with behaviour:

```php
enum LoyaltyTier: string
{
    case None = 'none';
    case Silver = 'silver';
    case Gold = 'gold';
}

enum SubOrderStatus: string
{
    case Pending = 'pending';
    case Notified = 'notified';
    case Failed = 'failed';
}
```

Cast them on the model (`'status' => SubOrderStatus::class`). Never compare raw strings.

## Expressions

- Use `match` over `switch`. `match` is strict, exhaustive and has no fall-through.
- Use `?->` and `??` instead of nested `isset` ladders.
- First-class callables: `array_map($this->price(...), $lines)`.
- Use `json_validate()` (8.3) before decoding when only validity matters.
- Use `intdiv()` for integer division. Never `/` in a money path (`rules/money.md`).

## Banned — 8.4+ only

Property hooks, asymmetric visibility (`public private(set)`), `new Foo()->bar()` without
wrapping parens, `array_find` / `array_any` / `array_all`, `#[\Deprecated]`, the `RoundingMode`
enum, `BcMath\Number`, the 8.5 pipe operator `|>`. Note: the PER 3.x examples use paren-less
`new`, so don't copy them literally.

## Errors

- Throw typed exceptions from `app/Exceptions/Domain/`, each extending `DomainException` with
  a stable `code()` string (`PRODUCT_UNAVAILABLE`).
- Never catch `\Throwable` to hide it. Catch the specific exception you can handle (for example
  `UniqueConstraintViolationException` in the idempotency path) and let the rest propagate.

## Comments

Good names first. Add a comment only for a *why* the code can't say (`// tie-break keeps
selection deterministic`). Docblocks only for array shapes PHPStan needs:
`/** @return array<int, PricedLine> */`.
