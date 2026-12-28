<?php

namespace App\Enums;

enum ItemType: string
{
    case File = 'file';
    case Text = 'text';
    case Textarea = 'textarea';
    case Date = 'date';
    case Select = 'select';
    case Number = 'number';
    case Checkbox = 'checkbox';

    public function label(): string
    {
        return match ($this) {
            self::File => __('app.item_types.file'),
            self::Text => __('app.item_types.text'),
            self::Textarea => __('app.item_types.textarea'),
            self::Date => __('app.item_types.date'),
            self::Select => __('app.item_types.select'),
            self::Number => __('app.item_types.number'),
            self::Checkbox => __('app.item_types.checkbox'),
        };
    }

    public function isFile(): bool
    {
        return $this === self::File;
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $type) => $type->value, self::cases());
    }
}
