<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;

#[FailOnUnknownFields]
final class ListOrdersRequest extends CustomerRequest
{
    /** @return array<string, list<string>> */
    #[\Override]
    public function rules(): array
    {
        return [
            // The last order id of the previous page: ids are ULIDs, so they sort by time.
            'cursor' => ['sometimes', 'string', 'ulid'],
        ];
    }

    public function cursor(): ?string
    {
        return $this->has('cursor') ? $this->string('cursor')->upper()->toString() : null;
    }
}
