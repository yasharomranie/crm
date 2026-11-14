<?php

namespace App\Models;

use App\Enums\PackageTier;
use Illuminate\Database\Eloquent\Model;

/**
 * A singleton row (always id=1): the software package this installation has.
 * It also holds the developer's changes to what each package includes
 * (module_tiers / action_tiers / permission_tiers: only the differences from
 * config/license-packages.php). Only a developer changes it. A fresh installation starts on the full
 * («طلایی») package so nothing existing is taken away.
 */
class LicenseSetting extends Model
{
    protected $fillable = ['tier', 'module_tiers', 'action_tiers', 'permission_tiers'];

    protected function casts(): array
    {
        return [
            'tier' => PackageTier::class,
            'module_tiers' => 'array',
            'action_tiers' => 'array',
            'permission_tiers' => 'array',
        ];
    }

    public static function current(): self
    {
        $setting = static::query()->firstOrCreate(['id' => 1], ['tier' => config('license-packages.default_tier')]);

        return $setting->wasRecentlyCreated ? $setting->refresh() : $setting;
    }
}
