<?php

namespace App\Enums;

enum Market: string
{
    case Sa = 'sa';
    case Eg = 'eg';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Sa => __('app.markets.sa'),
            self::Eg => __('app.markets.eg'),
            self::General => __('app.markets.general'),
        };
    }

    public static function fromCountry(?string $country): self
    {
        return match ($country) {
            'sa' => self::Sa,
            'eg' => self::Eg,
            default => self::General,
        };
    }
}
