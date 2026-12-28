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
}
