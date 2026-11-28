<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** A discount_rules row lacks a parameter its rule requires. Raised when the rules compile. */
final class MisconfiguredDiscountRule extends DomainException
{
    public function __construct(public readonly string $ruleKey, public readonly int $ruleId, string $problem)
    {
        parent::__construct("Discount rule [{$ruleKey}] row {$ruleId}: {$problem}");
    }

    #[\Override]
    public function code(): string
    {
        return 'INTERNAL_ERROR';
    }

    #[\Override]
    public function status(): int
    {
        return 500;
    }
}
