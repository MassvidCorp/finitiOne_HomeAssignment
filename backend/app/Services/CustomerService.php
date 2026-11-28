<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\CustomerData;
use App\Enums\LoyaltyTier;
use App\Exceptions\Domain\CustomerNotFound;
use App\Exceptions\Domain\EmailTaken;
use App\Models\Customer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Owns customers and v1:customer:{id}. */
final class CustomerService
{
    /** @throws CustomerNotFound */
    public function get(int $customerId): CustomerData
    {
        return Cache::remember("v1:customer:{$customerId}", config()->integer('marketplace.cache_ttl.customer'), static function () use ($customerId): CustomerData {
            $row = DB::table('customers')->where('id', $customerId)->first(['id', 'name', 'loyalty_tier']);
            if ($row === null) {
                throw new CustomerNotFound($customerId); // not cached: a later insert is seen at once
            }

            return self::toData($row);
        });
    }

    /**
     * A new account at the standard tier. The unique index decides a duplicate email, so there is
     * no check-then-insert race and no pre-check query.
     *
     * @throws EmailTaken
     */
    public function register(string $name, string $email, string $password): Customer
    {
        try {
            return Customer::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password, // hashed by the model's cast
                'loyalty_tier' => LoyaltyTier::None,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new EmailTaken();
        }
    }

    public static function fromModel(Customer $customer): CustomerData
    {
        return new CustomerData(
            id: (int) $customer->id,
            name: $customer->name,
            loyaltyTier: $customer->loyalty_tier,
        );
    }

    private static function toData(object $row): CustomerData
    {
        /** @var object{id: string, name: string, loyalty_tier: string} $row */
        return new CustomerData(
            id: (int) $row->id,
            name: $row->name,
            loyaltyTier: LoyaltyTier::from($row->loyalty_tier),
        );
    }
}
