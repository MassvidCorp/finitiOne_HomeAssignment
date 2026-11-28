<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LoyaltyTier;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * The shopper's account: the session guard authenticates against this table (config/auth.php).
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property LoyaltyTier $loyalty_tier
 */
#[Fillable(['name', 'email', 'loyalty_tier', 'password'])]
#[Hidden(['password', 'remember_token'])]
final class Customer extends Authenticatable
{
    /** @return array<string, string> */
    #[\Override]
    protected function casts(): array
    {
        return [
            'loyalty_tier' => LoyaltyTier::class,
            'password' => 'hashed',
        ];
    }
}
