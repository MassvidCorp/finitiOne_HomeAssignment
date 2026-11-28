<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Data\CustomerData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\CustomerResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Every response is { "customer": {...} | null }, so the SPA reads one shape. */
final class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $customer = $this->auth->register($request->name(), $request->email(), $request->password(), $request->session());

        return self::customer($request, $customer, 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $customer = $this->auth->login($request->email(), $request->password(), $request->clientIp(), $request->session());

        return self::customer($request, $customer);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request->session());

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        return self::customer($request, $this->auth->current());
    }

    private static function customer(Request $request, ?CustomerData $customer, int $status = 200): JsonResponse
    {
        return new JsonResponse(
            ['customer' => $customer === null ? null : (new CustomerResource($customer))->toArray($request)],
            $status,
        );
    }
}
