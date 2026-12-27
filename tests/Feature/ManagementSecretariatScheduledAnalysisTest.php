<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatReportScheduler;
use App\Domain\ManagementSecretariat\SecretariatScheduledAnalysis;
use App\Enums\SecretariatRole;
use App\Models\AiProvider;
use App\Models\Company;
use App\Models\SecretariatAiSetting;
use App\Models\SecretariatMembership;
use App\Models\SecretariatReportAnalysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ManagementSecretariatScheduledAnalysisTest extends TestCase
{
    use RefreshDatabase;
    public function test_report_survives_disabled_ai_and_explicit_enabled_analysis_is_once_only(): void
    {
        $now=Carbon::parse('2026-12-27 10:00:00','Asia/Tehran');
        $this->travelTo($now);
        $company=Company::factory()->create();
        $user=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>SecretariatRole::Chair,'is_active'=>true]);
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake(['https://example.test/*'=>Http::response(['choices'=>[['message'=>['content'=>'پیشنهاد نمونه برای بررسی.']]],'usage'=>['prompt_tokens'=>10,'completion_tokens'=>5]])]);
        $scheduler=app(SecretariatReportScheduler::class);
        $scheduler->save($user,$company->id,['name'=>'SYNTH-PRIVATE-ANALYSIS','focus'=>'overdue','period'=>'all','frequency'=>'daily','day_of_week'=>6,'jalali_day'=>1,'time'=>'08:00','is_active'=>true,'include_ai'=>true]);
        $this->assertSame(1,$scheduler->run($now));
        $dispatch=app(SecretariatScheduledAnalysis::class);
        $this->assertSame(1,$dispatch->dispatch());
        $this->assertSame('local',SecretariatReportAnalysis::sole()->state);
        $this->assertSame(0,$dispatch->dispatch());
        Http::assertNothingSent();
        AiProvider::query()->update(['is_active'=>false]);
        AiProvider::create(['name'=>'Synthetic provider','base_url'=>'https://example.test/v1','api_key'=>'fake-secret','default_model'=>'synthetic','is_active'=>true,'is_fallback'=>false]);
        SecretariatAiSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'daily_limit'=>1]);
        $tomorrow=$now->copy()->addDay();$this->travelTo($tomorrow);
        $this->assertSame(1,$scheduler->run($tomorrow));
        $this->assertSame(1,$dispatch->dispatch());
        $this->assertSame(0,$dispatch->dispatch());
        $row=SecretariatReportAnalysis::latest('id')->firstOrFail();
        $this->assertSame('completed',$row->state);
        $this->assertSame('پیشنهاد نمونه برای بررسی.',$row->suggestion);
        $this->assertNotSame($row->suggestion,$row->getRawOriginal('suggestion'));
        Http::assertSentCount(1);
        Http::assertSent(fn($request)=>!str_contains($request->body(),'SYNTH-PRIVATE-ANALYSIS')&&!isset($request['tools']));
        $next=$tomorrow->copy()->addDay();$this->travelTo($next);
        $this->assertSame(1,$scheduler->run($next));
        \App\Models\SecretariatReportSchedule::sole()->forceFill(['focus'=>'critical'])->save();
        $this->assertSame(0,$dispatch->dispatch());
        $this->assertSame('skipped',SecretariatReportAnalysis::latest('id')->firstOrFail()->state);
        Http::assertSentCount(1);
        $this->travelBack();
    }
}
