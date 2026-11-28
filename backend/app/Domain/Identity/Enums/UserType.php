<?php

namespace App\Domain\Identity\Enums;

enum UserType: string
{
    case Admin = 'admin';
    case Agent = 'agent';
    case Customer = 'customer';
}
