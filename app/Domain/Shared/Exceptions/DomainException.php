<?php

namespace App\Domain\Shared\Exceptions;

use App\Domain\Shared\Enums\ErrorCode;
use RuntimeException;

class DomainException extends RuntimeException
{
    /**
     * @param  array<string, array<int, string>>  $fields
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly array $fields = [],
        public readonly array $headers = [],
        public readonly ?int $retryAfter = null,
        ?string $message = null,
        public readonly array $context = [],
    ) {
        parent::__construct($message ?? $errorCode->message());
    }

    /**
     * @param  array<string, array<int, string>|string>  $fields
     */
    public static function validation(array $fields, ?string $message = null): self
    {
        $normalized = [];

        foreach ($fields as $key => $messages) {
            $normalized[$key] = is_array($messages) ? array_values($messages) : [$messages];
        }

        return new self(ErrorCode::VALIDATION_FAILED, $normalized, message: $message);
    }

    public static function unauthorized(ErrorCode $code = ErrorCode::AUTH_REQUIRED): self
    {
        return new self($code);
    }

    public static function forbidden(ErrorCode $code = ErrorCode::FORBIDDEN, ?string $message = null): self
    {
        return new self($code, message: $message);
    }

    public static function notFound(ErrorCode $code = ErrorCode::NOT_FOUND): self
    {
        return new self($code);
    }

    public function status(): int
    {
        return $this->errorCode->httpStatus();
    }
}
