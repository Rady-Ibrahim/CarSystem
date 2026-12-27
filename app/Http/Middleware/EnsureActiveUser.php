<?php

namespace App\Http\Middleware;

use App\Domain\Auth\Enums\UserStatus;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            throw DomainException::unauthorized();
        }

        if ($user->status !== UserStatus::Active || $user->trashed()) {
            throw new DomainException(ErrorCode::ACCOUNT_SUSPENDED);
        }

        return $next($request);
    }
}
