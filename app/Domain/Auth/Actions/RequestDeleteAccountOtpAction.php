<?php

namespace App\Domain\Auth\Actions;

use App\Domain\Auth\Enums\OtpPurpose;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\OtpService;
use App\Domain\Shared\Exceptions\DomainException;

class RequestDeleteAccountOtpAction
{
    public function __construct(private readonly OtpService $otp) {}

    public function execute(User $user, ?string $ip = null): void
    {
        if (! is_string($user->phone) || $user->phone === '') {
            throw DomainException::unauthorized();
        }

        $this->otp->request($user->phone, OtpPurpose::DeleteAccount, $ip, $user->id);
    }
}
