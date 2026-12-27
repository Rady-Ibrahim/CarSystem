<?php

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Auth\Enums\UserStatus;
use App\Domain\Auth\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;

class ManageUserAction
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function suspend(User $user, Admin $admin): User
    {
        if ($user->status === UserStatus::Deleted || $user->trashed()) {
            throw new DomainException(ErrorCode::INVALID_STATUS_TRANSITION);
        }

        if ($user->status === UserStatus::Suspended) {
            return $user;
        }

        $before = ['status' => $user->status->value];
        $user->forceFill(['status' => UserStatus::Suspended])->save();
        $this->audit->log('user.suspended', $user, $before, ['status' => UserStatus::Suspended->value], [], $admin);

        return $user->fresh();
    }

    public function reactivate(User $user, Admin $admin): User
    {
        if ($user->status === UserStatus::Deleted || $user->trashed()) {
            throw new DomainException(ErrorCode::INVALID_STATUS_TRANSITION);
        }

        if ($user->status === UserStatus::Active) {
            return $user;
        }

        $before = ['status' => $user->status->value];
        $user->forceFill(['status' => UserStatus::Active])->save();
        $this->audit->log('user.reactivated', $user, $before, ['status' => UserStatus::Active->value], [], $admin);

        return $user->fresh();
    }
}
