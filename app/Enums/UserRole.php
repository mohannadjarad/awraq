<?php

namespace App\Enums;

enum UserRole: string
{
    case Owner = 'owner';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('app.roles.owner'),
            self::Member => __('app.roles.member'),
        };
    }
}
