<?php

namespace App\Domain\Listings\Exceptions;

use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;

class InvalidStatusTransitionException extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct(ErrorCode::INVALID_STATUS_TRANSITION, message: $message);
    }
}
