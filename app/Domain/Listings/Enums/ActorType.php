<?php

namespace App\Domain\Listings\Enums;

enum ActorType: string
{
    case User = 'user';
    case Admin = 'admin';
    case System = 'system';
}
