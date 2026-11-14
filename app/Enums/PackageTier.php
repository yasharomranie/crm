<?php

namespace App\Enums;

/**
 * The software package an installation has bought. Higher tiers include
 * everything the lower ones have.
 */
enum PackageTier: string
{
    case Bronze = 'bronze';
    case Silver = 'silver';
    case Gold = 'gold';

    public function rank(): int
    {
        return match ($this) {
            self::Bronze => 1,
            self::Silver => 2,
            self::Gold => 3,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Bronze => 'برنزی',
            self::Silver => 'نقره‌ای',
            self::Gold => 'طلایی',
        };
    }

    /**
     * Whether this package includes something that needs $required.
     */
    public function covers(self $required): bool
    {
        return $this->rank() >= $required->rank();
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
