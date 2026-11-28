<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Exceptions\Http\RequestRejected;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

/** A request on a RequireCustomer route: the signed-in customer's id comes from the session. */
abstract class CustomerRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [];
    }

    public function customerId(): int
    {
        $id = Auth::guard('web')->id() ?? throw RequestRejected::unauthenticated();

        return (int) $id;
    }
}
