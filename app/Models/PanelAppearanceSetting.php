<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A singleton row (always id=1): whether the admin panel wears the modern
 * theme (public/css/panel-modern.css) or the classic Filament look, plus the
 * two sidebar options (collapsible to an icon rail; only the active module's
 * group open). The theme is off by default, so deploying changes nothing until someone switches it on, and
 * switching it off brings the classic look back at once, with no deploy.
 */
class PanelAppearanceSetting extends Model
{
    private const REQUEST_KEY = 'panel-appearance-setting';

    protected $fillable = ['use_modern_theme', 'sidebar_collapsible', 'sidebar_accordion', 'modern_dashboard'];

    protected function casts(): array
    {
        return [
            'use_modern_theme' => 'boolean',
            'sidebar_collapsible' => 'boolean',
            'sidebar_accordion' => 'boolean',
            'modern_dashboard' => 'boolean',
        ];
    }

    /**
     * One yes/no option of the panel look, read safely: while the table or
     * column is not there yet (deploy in progress) the answer is $default.
     */
    public static function flag(string $column, bool $default = true): bool
    {
        try {
            $row = request()->attributes->get(self::REQUEST_KEY);

            if (! $row instanceof self) {
                $row = static::current();
                request()->attributes->set(self::REQUEST_KEY, $row);
            }

            return (bool) ($row->{$column} ?? $default);
        } catch (\Throwable) {
            return $default;
        }
    }

    protected static function booted(): void
    {
        static::saved(fn () => request()->attributes->remove(self::REQUEST_KEY));
    }

    public static function current(): self
    {
        $setting = static::query()->firstOrCreate(['id' => 1], ['use_modern_theme' => false, 'sidebar_collapsible' => true, 'sidebar_accordion' => true, 'modern_dashboard' => true]);

        return $setting->wasRecentlyCreated ? $setting->refresh() : $setting;
    }
}
