<?php

declare(strict_types=1);

namespace App\Enums;

enum LoyaltyTier: string
{
    case None = 'none';
    case Silver = 'silver';
    case Gold = 'gold';
}
