<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\ReminderEngine;
use App\Domain\ManagementSecretariat\SecretariatSms;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\SecretariatNotificationOutbox;
use App\Models\SecretariatNotificationSetting;
use App\Models\SmsSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManagementSecretariatSmsTest extends TestCase
{
    use RefreshDatabase;
    public function test_sms_needs_verified_phone_consent_and_provider_acceptance(): void
    {
        $now=Carbon::parse('2026-12-27 10:00:00','Asia/Tehran');
        $this->travelTo($now);
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $employee=User::factory()->create(['is_active'=>true,'mobile'=>'09120000000']);
        $dev=User::factory()->create(['is_active'=>true]);
        $dev->assignRole(Role::findOrCreate('developer'));
        foreach ([[$chair,SecretariatRole::Chair],[$employee,SecretariatRole::Executor]] as [$u,$role]) {
            SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        }
        app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$employee->id,'title'=>'SYNTH-PRIVATE-SMS',
            'description'=>'خصوصی','expected_result'=>'نتیجه','due_at'=>$now->copy()->addDays(3)->toIso8601String(),'priority'=>'urgent','confidential'=>true],true);
        SecretariatNotificationSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'database_enabled'=>false,'sms_enabled'=>true,'sms_daily_cap'=>1]);
        SmsSetting::current()->fill(['is_enabled'=>true,'api_key'=>'fake-api-key','line_number'=>'300000000'])->save();
        Http::preventStrayRequests();
        Http::fake(['https://api.sms.ir/*'=>Http::response(['status'=>1,'data'=>['messageIds'=>[123]]])]);
        $engine=app(ReminderEngine::class);
        $this->assertSame(0,$engine->scan($now));
        $sms=app(SecretariatSms::class);
        $sms->verify($dev,$company->id,$employee,true);
        $this->assertSame(0,$engine->scan($now));
        $sms->consent($employee,$company->id,true);
        $this->assertSame(1,$engine->scan($now));
        $this->assertSame(1,$engine->dispatch($now));
        $this->assertSame('accepted',SecretariatNotificationOutbox::sole()->state);
        $this->assertSame(0,$engine->dispatch($now));
        Http::assertSentCount(1);
        Http::assertSent(fn($request)=>!str_contains($request->body(),'SYNTH-PRIVATE-SMS') && $request['mobiles']===['09120000000']);
        $employee->forceFill(['mobile'=>'09120000001'])->save();
        $this->assertFalse($sms->eligible(SecretariatNotificationSetting::sole(),$employee));
        $this->travelBack();
    }
}
