<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\BaleReportDelivery;
use App\Domain\ManagementSecretariat\SecretariatBaleBinding;
use App\Domain\ManagementSecretariat\SecretariatReportScheduler;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatBaleLink;
use App\Models\SecretariatBaleReportOutbox;
use App\Models\SecretariatBaleSetting;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ManagementSecretariatBaleReportDeliveryTest extends TestCase
{
    use RefreshDatabase;
    public function test_bale_scheduled_report_requires_both_opt_ins_and_never_resends(): void
    {
        $now=Carbon::parse('2026-12-27 10:00:00','Asia/Tehran');
        $this->travelTo($now);
        $company=Company::factory()->create();
        $user=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>SecretariatRole::Chair,'is_active'=>true]);
        SecretariatBaleSetting::forceCreate(['company_id'=>$company->id,'token'=>'123456789:synthetic_test_token','token_fingerprint'=>str_repeat('a',64),'is_enabled'=>true]);
        SecretariatBaleLink::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'chat_id'=>'123','bale_user_id'=>'123','confirmed_at'=>now(),'reports_enabled'=>false]);
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake(['https://tapi.bale.ai/*'=>Http::response(['ok'=>true,'result'=>['message_id'=>1]])]);
        $scheduler=app(SecretariatReportScheduler::class);
        $scheduler->save($user,$company->id,['name'=>'SYNTH-PRIVATE-SCHEDULE','focus'=>'overdue','period'=>'all','frequency'=>'daily','day_of_week'=>6,'jalali_day'=>1,'time'=>'08:00','is_active'=>true,'bale_enabled'=>true]);
        $delivery=app(BaleReportDelivery::class);
        $this->assertSame(1,$scheduler->run($now));
        $this->assertSame(0,$delivery->dispatch());
        $this->assertSame('skipped',SecretariatBaleReportOutbox::sole()->state);
        Http::assertNothingSent();
        app(SecretariatBaleBinding::class)->reportsConsent($user,$company->id,true);
        $tomorrow=$now->copy()->addDay();$this->travelTo($tomorrow);
        $this->assertSame(1,$scheduler->run($tomorrow));
        $this->assertSame(1,$delivery->dispatch());
        $this->assertSame(0,$delivery->dispatch());
        Http::assertSentCount(1);
        Http::assertSent(fn($request)=>!str_contains($request->body(),'SYNTH-PRIVATE-SCHEDULE'));
        $this->assertSame('accepted',SecretariatBaleReportOutbox::latest('id')->firstOrFail()->state);
        // Queued report must not change its original scope on an edit.
        $next=$tomorrow->copy()->addDay();$this->travelTo($next);
        $this->assertSame(1,$scheduler->run($next));
        \App\Models\SecretariatReportSchedule::sole()->forceFill(['focus'=>'critical'])->save();
        $this->assertSame(0,$delivery->dispatch());
        $this->assertSame('skipped',SecretariatBaleReportOutbox::latest('id')->firstOrFail()->state);
        Http::assertSentCount(1);
        $this->travelBack();
    }
}
