<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\SecretariatAssistant;
use App\Enums\SecretariatRole;
use App\Models\AiProvider;
use App\Models\Company;
use App\Models\SecretariatAiRun;
use App\Models\SecretariatAiSetting;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManagementSecretariatAssistantTest extends TestCase
{
    use RefreshDatabase;
    private function member(Company $company,SecretariatRole $role): User
    {
        $user=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        return $user;
    }

    public function test_private_scope_local_fallback_anonymous_provider_and_daily_limit(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $one=$this->member($company,SecretariatRole::Executor);
        $two=$this->member($company,SecretariatRole::Executor);
        foreach ([[$one,'SYNTH-VISIBLE-AI'],[$two,'SYNTH-PRIVATE-AI']] as [$who,$title]) {
            app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$who->id,
                'title'=>$title,'description'=>'شرح خصوصی','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),
                'priority'=>'critical','confidential'=>true],true);
        }
        AiProvider::query()->update(['is_active'=>false]);
        AiProvider::create(['name'=>'Synthetic provider','base_url'=>'https://example.test/v1','api_key'=>'fake-secret','default_model'=>'synthetic','is_active'=>true,'is_fallback'=>false]);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/*'=>Http::response(['choices'=>[['message'=>['content'=>'اول کار بحرانی را بررسی کنید.']]],'usage'=>['prompt_tokens'=>10,'completion_tokens'=>5]])]);
        $service=app(SecretariatAssistant::class);
        $local=$service->analyze($one,$company->id,'SYNTH-QUESTION محرمانه بحرانی');
        $this->assertSame('local',$local['status']);
        $this->assertSame(1,$local['metrics']['critical']);
        $this->assertSame(['SYNTH-VISIBLE-AI'],$local['rows']->pluck('title')->all());
        Http::assertNothingSent();
        SecretariatAiSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'daily_limit'=>1]);
        $answer=$service->analyze($one,$company->id,'SYNTH-QUESTION محرمانه بحرانی');
        $this->assertSame('ai',$answer['status']);
        Http::assertSent(function ($request) {
            $body=$request->body();
            return !str_contains($body,'SYNTH-') && !str_contains($body,'شرح') && !isset($request['tools']);
        });
        $this->assertSame(10,(int)SecretariatAiRun::firstOrFail()->prompt_tokens);
        $this->assertSame('local',$service->analyze($one,$company->id,'بحرانی')['status']);
        Http::assertSentCount(1);
        $this->actingAs($one)->get('/admin/management-secretariat-assistant')->assertOk()->assertSee('دبیر هوشمند');
    }
}
