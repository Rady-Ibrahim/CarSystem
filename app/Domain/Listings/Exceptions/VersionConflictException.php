<?php

namespace App\Domain\Listings\Exceptions;

use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;

class VersionConflictException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct(ErrorCode::CONTENT_VERSION_CONFLICT, message: $message);
    }
}
