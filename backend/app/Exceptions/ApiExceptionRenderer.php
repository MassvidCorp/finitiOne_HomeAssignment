<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Exceptions\Domain\DomainException;
use App\Http\Middleware\AssignRequestId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Turns every exception on an api/* route into the one error envelope (rules/api-contract.md):
 * { "error": { "code", "message", "details" }, "request_id" }. Registered in bootstrap/app.php.
 */
final class ApiExceptionRenderer
{
    private const array HTTP_CODES = [
        404 => 'NOT_FOUND',
        405 => 'METHOD_NOT_ALLOWED',
        419 => 'CSRF_TOKEN_MISMATCH', // Laravel turns a TokenMismatchException into a 419
        429 => 'TOO_MANY_REQUESTS',
    ];

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null; // anything else keeps Laravel's default rendering
        }

        return match (true) {
            $e instanceof DomainException => self::envelope($request, $e->status(), $e->code(), $e->getMessage(), $e->details()),
            $e instanceof ValidationException => self::envelope($request, 422, 'VALIDATION_FAILED', 'The request is invalid.', ['fields' => $e->errors()]),
            $e instanceof HttpExceptionInterface => self::envelope(
                $request,
                $e->getStatusCode(),
                self::HTTP_CODES[$e->getStatusCode()] ?? 'HTTP_ERROR',
                $e->getMessage() !== '' ? $e->getMessage() : JsonResponse::$statusTexts[$e->getStatusCode()] ?? 'Error',
                headers: $e->getHeaders(),
            ),
            default => self::envelope(
                $request,
                500,
                'INTERNAL_ERROR',
                'Something went wrong. Quote the request id when reporting it.',
                // Never a trace: with APP_DEBUG on, only the class and message help debugging.
                config()->boolean('app.debug') ? ['exception' => $e::class, 'message' => $e->getMessage()] : [],
            ),
        };
    }

    /**
     * @param array<string, mixed> $details
     * @param array<string, string> $headers
     */
    private static function envelope(Request $request, int $status, string $code, string $message, array $details = [], array $headers = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }

        return new JsonResponse(
            ['error' => $error, 'request_id' => $request->attributes->get(AssignRequestId::ATTRIBUTE)],
            $status,
            $headers,
        );
    }
}
