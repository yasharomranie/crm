<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A singleton row (always id=1): whether the admin panel wears the modern
 * theme (public/css/panel-modern.css) or the classic Filament look. Off by
 * default, so deploying changes nothing until someone switches it on, and
 * switching it off brings the classic look back at once, with no deploy.
 */
class PanelAppearanceSetting extends Model
{
    protected $fillable = ['use_modern_theme'];

    protected function casts(): array
    {
        return [
            'use_modern_theme' => 'boolean',
        ];
    }

    public static function current(): self
    {
        $setting = static::query()->firstOrCreate(['id' => 1], ['use_modern_theme' => false]);

        return $setting->wasRecentlyCreated ? $setting->refresh() : $setting;
    }
}
