<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ListProductsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'category' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'cursor' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function categoryId(): ?int
    {
        return $this->filled('category') ? $this->integer('category') : null;
    }

    public function search(): string
    {
        return $this->string('search')->toString();
    }

    public function cursor(): ?int
    {
        return $this->filled('cursor') ? $this->integer('cursor') : null;
    }
}
