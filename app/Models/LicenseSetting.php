<?php

namespace App\Models;

use App\Enums\PackageTier;
use Illuminate\Database\Eloquent\Model;

/**
 * A singleton row (always id=1): the software package this installation has.
 * Only a developer changes it. A fresh installation starts on the full
 * («طلایی») package so nothing existing is taken away.
 */
class LicenseSetting extends Model
{
    protected $fillable = ['tier'];

    protected function casts(): array
    {
        return [
            'tier' => PackageTier::class,
        ];
    }

    public static function current(): self
    {
        $setting = static::query()->firstOrCreate(['id' => 1], ['tier' => config('license-packages.default_tier')]);

        return $setting->wasRecentlyCreated ? $setting->refresh() : $setting;
    }
}
