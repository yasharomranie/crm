<?php

namespace Tests\Feature;

use App\Filament\Pages\SmsSettings as SmsSettingsPage;
use App\Models\SmsSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SmsSettingsPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin']));

        return $admin;
    }

    public function test_saving_the_form_persists_the_singleton_sms_setting_row(): void
    {
        Livewire::actingAs($this->admin())
            ->test(SmsSettingsPage::class)
            ->fillForm([
                'is_enabled' => true,
                'api_key' => 'test-api-key',
                'line_number' => '3000123456',
            ])
            ->call('save');

        $setting = SmsSetting::current();

        $this->assertTrue($setting->is_enabled);
        $this->assertSame('test-api-key', $setting->api_key);
        $this->assertSame('3000123456', $setting->line_number);
    }

    public function test_sending_a_test_uses_saved_settings_and_normalizes_persian_digits(): void
    {
        SmsSetting::current()->update([
            'is_enabled' => true,
            'api_key' => 'stored-key',
            'line_number' => '3000123456',
        ]);
        Http::fake(['api.sms.ir/*' => Http::response(['status' => 1])]);

        Livewire::actingAs($this->admin())
            ->test(SmsSettingsPage::class)
            ->callAction('sendTestSms', data: ['mobile' => '۰۹۱۲۳۴۵۶۷۸۹'])
            ->assertNotified('پنل پیامک درخواست ارسال را پذیرفت.');

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->hasHeader('X-API-KEY', 'stored-key')
            && $request['lineNumber'] === '3000123456'
            && $request['mobiles'] === ['09123456789']);
    }

    public function test_provider_rejection_with_http_success_is_not_reported_as_accepted(): void
    {
        SmsSetting::current()->update([
            'is_enabled' => true,
            'api_key' => 'stored-key',
            'line_number' => '3000123456',
        ]);
        Http::fake(['api.sms.ir/*' => Http::response(['status' => 0])]);

        Livewire::actingAs($this->admin())
            ->test(SmsSettingsPage::class)
            ->callAction('sendTestSms', data: ['mobile' => '09123456789'])
            ->assertNotified('پنل پیامک درخواست ارسال را رد کرد.');
    }

    public function test_disabled_settings_and_invalid_mobile_do_not_send_requests(): void
    {
        Http::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(SmsSettingsPage::class)
            ->callAction('sendTestSms', data: ['mobile' => '123'])
            ->assertHasFormErrors(['mobile']);

        Livewire::actingAs($admin)
            ->test(SmsSettingsPage::class)
            ->callAction('sendTestSms', data: ['mobile' => '09123456789'])
            ->assertNotified('تنظیمات پیامک کامل یا فعال نیست.');

        Http::assertNothingSent();
    }

    public function test_a_setting_disabled_with_no_api_key_is_reported_as_not_usable(): void
    {
        $setting = SmsSetting::current();

        $this->assertFalse($setting->isUsable());
    }
}
