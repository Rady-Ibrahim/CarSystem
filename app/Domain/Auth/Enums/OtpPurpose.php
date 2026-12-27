<?php

namespace App\Domain\Auth\Enums;

enum OtpPurpose: string
{
    case Login = 'login';
    case DeleteAccount = 'delete_account';
}
