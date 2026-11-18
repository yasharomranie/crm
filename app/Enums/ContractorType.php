<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ContractorType: string implements HasLabel
{
    case Legal = 'legal';
    case Individual = 'individual';

    public function getLabel(): string
    {
        return match ($this) {
            self::Legal => 'حقوقی (شرکت)',
            self::Individual => 'حقیقی (شخص)',
        };
    }
}
