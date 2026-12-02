<?php

namespace App\Enums;

/** Whether customers pick one choice (radio) or several (checkboxes) in an option group. */
enum SelectionType: string
{
    case Single = 'single';
    case Multiple = 'multiple';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Customer picks one',
            self::Multiple => 'Customer picks several',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
