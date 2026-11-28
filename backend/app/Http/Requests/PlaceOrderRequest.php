<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;

#[FailOnUnknownFields]
final class PlaceOrderRequest extends CartRequest
{
    /** @return array<string, list<string>> */
    #[\Override]
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'expected_total_agorot' => ['required', 'integer', 'min:0'],
        ];
    }

    public function expectedTotalAgorot(): int
    {
        return $this->integer('expected_total_agorot');
    }

    /** The header RequireIdempotencyKey has already checked. */
    public function idempotencyKey(): string
    {
        return (string) $this->header('Idempotency-Key');
    }
}
