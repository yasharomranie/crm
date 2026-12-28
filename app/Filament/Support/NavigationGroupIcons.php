<?php

namespace App\Filament\Support;

use Throwable;

/**
 * One icon per sidebar module (navigation group), shown instead of the pages'
 * icons when the sidebar is collapsed to its icon rail. Heroicon names (outline
 * set). A module not listed here gets the generic «squares» icon.
 */
class NavigationGroupIcons
{
    /**
     * @var array<string, string>
     */
    public const ICONS = [
        'دستیار هوشمند مدیریتی' => 'heroicon-o-sparkles',
        'حقوقی و قرارداد' => 'heroicon-o-scale',
        'زیرساخت سازمانی' => 'heroicon-o-building-office-2',
        'فرم‌ساز و گردش‌کار' => 'heroicon-o-clipboard-document-check',
        'دبیرخانه هوشمند مدیریت' => 'heroicon-o-clipboard-document-check',
        'وظایف و پروژه‌ها' => 'heroicon-o-clipboard-document-list',
        'اقامتی و هتلداری' => 'heroicon-o-home-modern',
        'CRM و مشتریان' => 'heroicon-o-users',
        'مدیریت اسناد' => 'heroicon-o-document-text',
        'ارتباطات داخلی' => 'heroicon-o-chat-bubble-left-right',
        'حضور و غیاب' => 'heroicon-o-clock',
        'وب‌اپ مشتریان' => 'heroicon-o-device-phone-mobile',
        'پروژه‌های دیجیتال' => 'heroicon-o-globe-alt',
        'مرکز سئو' => 'heroicon-o-magnifying-glass-circle',
        'گیشه بلیط' => 'heroicon-o-ticket',
        'راهنمای هوشمند گردشگری' => 'heroicon-o-camera',
        'تریپ‌پلنر' => 'heroicon-o-map',
    ];

    public const FALLBACK = 'heroicon-o-squares-2x2';

    /**
     * Group label => inline SVG markup, for the labels given (or all known ones).
     *
     * @param  list<string>|null  $labels
     * @return array<string, string>
     */
    public static function svgs(?array $labels = null): array
    {
        $labels ??= array_keys(self::ICONS);
        $svgs = [];

        foreach ($labels as $label) {
            $svgs[$label] = self::render(self::ICONS[$label] ?? self::FALLBACK);
        }

        return $svgs;
    }

    private static function render(string $icon): string
    {
        try {
            return svg($icon, 'pm-rail-svg')->toHtml();
        } catch (Throwable) {
            try {
                return svg(self::FALLBACK, 'pm-rail-svg')->toHtml();
            } catch (Throwable) {
                return '';
            }
        }
    }
}
