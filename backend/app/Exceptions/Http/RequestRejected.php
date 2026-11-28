<?php

declare(strict_types=1);

namespace App\Exceptions\Http;

use App\Exceptions\Domain\DomainException;

/** A request the API middleware turned away before it reached a controller. */
final class RequestRejected extends DomainException
{
    private function __construct(private readonly string $errorCode, private readonly int $httpStatus, string $message)
    {
        parent::__construct($message);
    }

    public static function notAcceptable(): self
    {
        return new self('NOT_ACCEPTABLE', 406, 'This API only responds with application/json.');
    }

    public static function unsupportedMediaType(): self
    {
        return new self('UNSUPPORTED_MEDIA_TYPE', 415, 'Send the request body as application/json.');
    }

    public static function malformedJson(): self
    {
        return new self('MALFORMED_JSON', 400, 'The request body is not valid JSON.');
    }

    public static function unauthenticatedClient(): self
    {
        return new self('UNAUTHENTICATED_CLIENT', 401, 'A valid X-Api-Key header is required.');
    }

    public static function idempotencyKeyRequired(): self
    {
        return new self('IDEMPOTENCY_KEY_REQUIRED', 400, 'Send an Idempotency-Key header: 16 to 64 characters of A-Z, a-z, 0-9, _ or -.');
    }

    public static function unauthenticated(): self
    {
        return new self('UNAUTHENTICATED', 401, 'Sign in to continue.');
    }

    public static function sessionRequired(): self
    {
        return new self('SESSION_REQUIRED', 400, 'Signing in needs a browser session: call this from the web app after GET /sanctum/csrf-cookie.');
    }

    #[\Override]
    public function code(): string
    {
        return $this->errorCode;
    }

    #[\Override]
    public function status(): int
    {
        return $this->httpStatus;
    }
}
