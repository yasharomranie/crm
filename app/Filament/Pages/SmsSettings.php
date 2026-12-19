<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\SmsSetting;
use App\Support\IranianIdentity;
use App\Support\SmsGateway;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A singleton settings screen (backs the single SmsSetting row, see that
 * model), not a CRUD resource - every part of the system that sends SMS
 * (starting with App\Support\SmsGateway, used by event reminders) reads
 * its sms.ir credentials from here rather than from .env, so they only
 * ever need to be entered once, by an admin, from the panel.
 */
class SmsSettings extends Page implements HasForms
{
    use HasAccessControlledPage;
    use InteractsWithForms;

    protected string $view = 'filament.pages.sms-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|\UnitEnum|null $navigationGroup = 'زیرساخت سازمانی';

    protected static ?string $navigationLabel = 'تنظیمات پیامک';

    protected static ?string $title = 'تنظیمات پیامک (sms.ir)';

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public static function accessControlPermission(): string
    {
        return 'sms-settings.access';
    }

    public function mount(): void
    {
        $setting = SmsSetting::current();

        $this->form->fill([
            'is_enabled' => $setting->is_enabled,
            'api_key' => $setting->api_key,
            'line_number' => $setting->line_number,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Toggle::make('is_enabled')
                    ->label('فعال بودن ارسال پیامک')
                    ->helperText('تا وقتی فعال نباشد و کلید API/شماره خط تنظیم نشود، هیچ پیامکی از سامانه ارسال نمی‌شود.'),
                TextInput::make('api_key')
                    ->label('کلید API سامانه پیامکی (sms.ir)')
                    ->password()
                    ->revealable()
                    ->maxLength(500),
                TextInput::make('line_number')
                    ->label('شماره خط ارسال')
                    ->maxLength(50),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTestSms')
                ->label('ارسال پیامک آزمایشی')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->authorize(fn (): bool => static::canAccess())
                ->modalDescription('یک پیامک واقعی با تنظیمات ذخیره‌شده به شمارهٔ زیر ارسال می‌شود.')
                ->modalSubmitActionLabel('ارسال پیامک')
                ->schema([
                    TextInput::make('mobile')
                        ->label('شمارهٔ موبایل گیرنده')
                        ->placeholder('09123456789')
                        ->tel()
                        ->required()
                        ->maxLength(20)
                        ->regex('/^[0۰٠][9۹٩][0-9۰-۹٠-٩]{9}$/uD')
                        ->validationMessages(['regex' => 'شمارهٔ موبایل را با ۰۹ و به‌صورت ۱۱ رقمی وارد کنید.']),
                ])
                ->action(fn (array $data) => $this->sendTestSms($data['mobile'])),
        ];
    }

    private function sendTestSms(string $mobile): void
    {
        abort_unless(static::canAccess(), 403);

        $result = RateLimiter::attempt(
            'sms-settings:test:'.auth()->id(),
            3,
            fn () => SmsGateway::sendWithResult(
                IranianIdentity::digits($mobile),
                'این پیامک آزمایشی سامانه مدیریت یکپارچه است.',
            ),
        );

        $notification = Notification::make();

        match ($result) {
            SmsGateway::ACCEPTED => $notification->success()
                ->title('پنل پیامک درخواست ارسال را پذیرفت.')
                ->body('برای تأیید تحویل، دریافت پیامک را روی گوشی بررسی کنید.'),
            SmsGateway::NOT_CONFIGURED => $notification->warning()
                ->title('تنظیمات پیامک کامل یا فعال نیست.')
                ->body('فعال‌بودن ارسال، کلید API و شمارهٔ خط را بررسی و ذخیره کنید.'),
            SmsGateway::UNREACHABLE => $notification->danger()
                ->title('ارتباط با پنل پیامک برقرار نشد.')
                ->body('دسترسی سرور به sms.ir را بررسی کنید.'),
            SmsGateway::UNCONFIRMED => $notification->warning()
                ->title('پنل پیامک وضعیت ارسال را تأیید نکرد.')
                ->body('پیش از ارسال دوباره، گزارش ارسال را در پنل پیامک بررسی کنید.'),
            false => $notification->warning()
                ->title('سقف ارسال آزمایشی در این دقیقه پر شد.'),
            default => $notification->danger()
                ->title('پنل پیامک درخواست ارسال را رد کرد.')
                ->body('اعتبار پنل، کلید API و مجوز ارسال از خط را بررسی کنید.'),
        };

        $notification->send();
    }

    public function save(): void
    {
        SmsSetting::current()->update($this->form->getState());

        Notification::make()->title('تنظیمات پیامک ذخیره شد.')->success()->send();
    }
}
