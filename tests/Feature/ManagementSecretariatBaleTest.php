<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatBaleBinding;
use App\Domain\ManagementSecretariat\SecretariatBalePoller;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatBaleSetting;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManagementSecretariatBaleTest extends TestCase
{
    use RefreshDatabase;
    public function test_explicit_connection_check_never_sends_or_modifies_webhook(): void
    {
        $company=Company::factory()->create();
        $dev=User::factory()->create(['is_active'=>true]);
        $dev->assignRole(Role::findOrCreate('developer'));
        $binding=app(SecretariatBaleBinding::class);
        $binding->configure($dev,$company->id,'123456789:synthetic_test_token',false);
        Http::preventStrayRequests();
        Http::fake([
            'https://tapi.bale.ai/*/getMe'=>Http::response(['ok'=>true,'result'=>['id'=>99,'is_bot'=>true]]),
            'https://tapi.bale.ai/*/getWebhookInfo'=>Http::response(['ok'=>true,'result'=>['url'=>'https://example.test/other-service']]),
        ]);
        $api=app(\App\Domain\ManagementSecretariat\BaleApi::class);
        $this->assertSame('webhook',$api->diagnose($dev,$company->id));
        $this->assertSame('limited',$api->diagnose($dev,$company->id));
        $this->assertFalse(SecretariatBaleSetting::sole()->is_enabled);
        Http::assertSentCount(2);
        Http::assertNotSent(fn($request)=>str_contains($request->url(),'sendMessage') || str_contains($request->url(),'deleteWebhook'));
        $user=User::factory()->create(['is_active'=>true]);
        try { $api->diagnose($user,$company->id);$this->fail('Unauthorized provider call'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        Http::assertSentCount(2);
    }

    public function test_private_pair_requires_second_confirmation_and_update_is_idempotent(): void
    {
        $company=Company::factory()->create();
        $user=User::factory()->create(['is_active'=>true]);
        $dev=User::factory()->create(['is_active'=>true]);
        $dev->assignRole(Role::findOrCreate('developer'));
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>SecretariatRole::Chair,'is_active'=>true]);
        Http::preventStrayRequests();
        Http::fake(['https://tapi.bale.ai/*'=>Http::response(['ok'=>true,'result'=>['message_id'=>1]])]);
        $binding=app(SecretariatBaleBinding::class);
        $binding->configure($dev,$company->id,'123456789:synthetic_test_token',true);
        $setting=SecretariatBaleSetting::sole();
        $this->assertNotSame('123456789:synthetic_test_token',$setting->getRawOriginal('token'));
        $code=$binding->issue($user,$company->id);
        $poller=app(SecretariatBalePoller::class);
        $msg=fn(int $id,string $type,string $text)=>['update_id'=>$id,'message'=>['chat'=>['id'=>100,'type'=>$type],'from'=>['id'=>100,'is_bot'=>false],'date'=>now()->timestamp,'text'=>$text]];
        $this->assertFalse($poller->process($setting,$msg(1,'group','/link '.$code)));
        $this->assertTrue($poller->process($setting,$msg(2,'private','/link '.$code)));
        $this->assertFalse($poller->process($setting,$msg(2,'private','/link '.$code)));
        $this->assertNull($binding->recipient($setting,'100','100'));
        $this->assertFalse($poller->process($setting,$msg(3,'private','/report')));
        $binding->confirm($user,$company->id,true);
        $this->assertSame($user->id,$binding->recipient($setting,'100','100')->id);
        $this->assertNull($binding->recipient($setting,'100','200'));
        $this->assertTrue($poller->process($setting,$msg(4,'private','/report')));
        Http::assertSentCount(2);
        $binding->confirm($user,$company->id,false);
        $this->assertFalse($poller->process($setting,$msg(5,'private','/report')));
        Http::assertSentCount(2);
    }

    public function test_bale_private_manager_can_preview_and_confirm_review_through_fake_transport(): void
    {
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $worker=User::factory()->create(['is_active'=>true]);
        $dev=User::factory()->create(['is_active'=>true]);$dev->assignRole(Role::findOrCreate('developer'));
        foreach([[$chair,SecretariatRole::Chair],[$worker,SecretariatRole::Executor]] as [$u,$role]){
            SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        }
        Http::preventStrayRequests();
        Http::fake(['https://tapi.bale.ai/*'=>Http::response(['ok'=>true,'result'=>['message_id'=>1]])]);
        $binding=app(SecretariatBaleBinding::class);
        $binding->configure($dev,$company->id,'123456789:synthetic_test_token',true);
        $setting=SecretariatBaleSetting::sole();
        $code=$binding->issue($chair,$company->id);
        $poller=app(SecretariatBalePoller::class);
        $msg=fn(int $id,string $text,int $sender=100)=>['update_id'=>$id,'message'=>['chat'=>['id'=>$sender,'type'=>'private'],'from'=>['id'=>$sender,'is_bot'=>false],'date'=>now()->timestamp,'text'=>$text]];
        $this->assertTrue($poller->process($setting,$msg(100,'/link '.$code)));
        $binding->confirm($chair,$company->id,true);
        $record=app(\App\Domain\ManagementSecretariat\DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$worker->id,'title'=>'محتوای محرمانه نباید برگردد','description'=>'شرح','expected_result'=>'نتیجه','priority'=>'normal','due_at'=>now()->addDay()->toDateTimeString(),'confidential'=>true],true);
        $flow=app(\App\Domain\ManagementSecretariat\DirectiveWorkflow::class);
        $flow->receive($worker,$record);$flow->start($worker,$record);$flow->submit($worker,$record,'نتیجه');
        $this->assertTrue($poller->process($setting,$msg(101,'/decisions')));
        $this->assertTrue($poller->process($setting,$msg(102,'/approve '.$record->public_id.' تایید')));
        $last=Http::recorded()->last()[0]->data()['text'];
        $this->assertStringContainsString($record->public_id,$last);
        $this->assertStringNotContainsString('محتوای محرمانه نباید برگردد',$last);
        preg_match('/\/confirm ([a-f0-9]{24})/',$last,$m);
        $this->assertSame('awaiting_review',$record->fresh()->status->value);
        $this->assertFalse($poller->process($setting,$msg(103,'/confirm '.$m[1],200)));
        $this->assertSame('awaiting_review',$record->fresh()->status->value);
        $this->assertTrue($poller->process($setting,$msg(104,'/confirm '.$m[1])));
        $this->assertSame('closed',$record->fresh()->status->value);
        $this->assertFalse($poller->process($setting,$msg(104,'/confirm '.$m[1])));
        $this->assertSame(1,$record->events()->where('event_type','closed')->count());
        $this->assertTrue($poller->process($setting,$msg(105,'چه دستورهایی عقب افتاده‌اند؟')));
        $answer=Http::recorded()->last()[0]->data()['text'];
        $this->assertStringContainsString('آمار کل دستورهای مجاز سازمان',$answer);
        $this->assertStringNotContainsString('محتوای محرمانه نباید برگردد',$answer);
        $this->assertTrue($poller->process($setting,$msg(106,'به رضا بگو گزارش فروش را آماده کند')));
        $this->assertStringContainsString('هیچ دستوری تغییر نکرد',Http::recorded()->last()[0]->data()['text']);
        $this->assertSame(1,\App\Models\ManagementDirective::count());
        Http::assertSentCount(6);
    }
}
