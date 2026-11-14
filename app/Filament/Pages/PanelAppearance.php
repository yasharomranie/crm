<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\PanelAppearanceSetting;
use BackedEnum;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * The one switch between the classic panel look and the modern theme.
 * If the modern theme ever looks broken, open this page with «?classic=1»
 * at the end of its address to see the classic look and switch it off.
 */
class PanelAppearance extends Page implements HasForms
{
    use HasAccessControlledPage;
    use InteractsWithForms;

    protected string $view = 'filament.pages.panel-appearance';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|\UnitEnum|null $navigationGroup = 'زیرساخت سازمانی';

    protected static ?string $navigationLabel = 'ظاهر پنل';

    protected static ?string $title = 'ظاهر پنل مدیریت';

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public static function accessControlPermission(): string
    {
        return 'panel-appearance.access';
    }

    public function mount(): void
    {
        $this->form->fill(PanelAppearanceSetting::current()->only(['use_modern_theme', 'sidebar_collapsible', 'sidebar_accordion', 'modern_dashboard']));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Toggle::make('use_modern_theme')
                    ->label('ظاهر جدید (مدرن) فعال باشد')
                    ->helperText('خاموش یعنی ظاهر قبلی پنل. این کلید برای همهٔ کاربران است و هر زمان خاموشش کنید همان لحظه ظاهر قبلی برمی‌گردد، بدون دیپلوی.'),
                Toggle::make('modern_dashboard')
                    ->label('داشبورد مدیریتی زنده و انیمیشنی')
                    ->helperText('نمودارهای زنده و متحرک (ECharts) با آمار اقامت، درآمد، فروش و کارها بالای داشبورد. خاموش یعنی همان کارت‌ها و نمودارهای ساده قبلی.'),
                Toggle::make('sidebar_collapsible')
                    ->label('منوی کناری قابل جمع‌شدن باشد')
                    ->helperText('روی رایانه، منو با یک دکمه به ستونی از آیکن‌ها جمع می‌شود و صفحه جای بیشتری می‌گیرد.'),
                Toggle::make('sidebar_accordion')
                    ->label('فقط ماژول فعال باز باشد')
                    ->helperText('زیرمنوی ماژولی که در آن هستید باز می‌ماند و بقیه بسته‌اند؛ با باز کردن یک ماژول، قبلی خودکار بسته می‌شود.'),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        PanelAppearanceSetting::current()->update($this->form->getState());

        Notification::make()->title('ظاهر پنل ذخیره شد. صفحه را یک بار تازه کنید.')->success()->send();
    }
}
