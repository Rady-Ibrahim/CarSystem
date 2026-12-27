<?php

namespace App\Domain\Admin\Enums;

enum AdminRole: string
{
    case Moderator = 'moderator';
    case SuperAdmin = 'super_admin';
}
