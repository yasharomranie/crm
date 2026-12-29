<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\SecretariatInbox;
use App\Enums\SecretariatRole;
use App\Livewire\SecretariatNotificationBell;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use App\Notifications\SecretariatDirectiveReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

final class ManagementSecretariatNotificationBellTest extends TestCase
{
    use RefreshDatabase;
    private function member(Company $company,SecretariatRole $role): User
    {
        $user=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        return $user;
    }

    public function test_bell_displays_existing_internal_notification_and_prevents_cross_account_read(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $one=$this->member($company,SecretariatRole::Executor);
        $two=$this->member($company,SecretariatRole::Executor);
        foreach ([$one,$two] as $i=>$who) {
            $directive=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$who->id,'title'=>'آزمون '.$i,'description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),'priority'=>'normal','confidential'=>true],true);
            Notification::sendNow($who,new SecretariatDirectiveReminder('manual_followup',$directive->public_id,'database'));
            if ($i===0) { $ownDirective=$directive; }
        }
        $own=$one->notifications()->sole();
        $other=$two->notifications()->sole();
        $this->assertArrayNotHasKey('format',$own->data);
        $this->assertSame(1,app(SecretariatInbox::class)->query($one,true,false)->count());
        $this->actingAs($one)->get('/admin/management-secretariat-dashboard')->assertOk()->assertSee('اعلان‌های دبیرخانه');
        Livewire::test(SecretariatNotificationBell::class)->call('toggle')->assertSee('مدیر از شما درخواست پیگیری')->call('markRead',$own->id);
        $this->assertNotNull($own->fresh()->read_at);
        try { app(SecretariatInbox::class)->markRead($one,$other->id,true,false); $this->fail('foreign record accessed'); }
        catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){$this->assertNull($other->fresh()->read_at);}
        $this->get('/admin/management-secretariat-dashboard?directive='.$ownDirective->public_id)->assertOk()->assertSee('آزمون 0');
        SecretariatMembership::where('user_id',$one->id)->where('company_id',$company->id)->update(['is_active'=>false]);
        $this->assertSame(0,app(SecretariatInbox::class)->query($one,true,false)->count());
    }

    public function test_bell_caps_badge_and_keeps_real_count_with_paginated_notices(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $directive=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$worker->id,'title'=>'آزمون شمارنده','description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),'priority'=>'normal'],true);
        for($i=0;$i<100;$i++) Notification::sendNow($worker,new SecretariatDirectiveReminder('manual_followup',$directive->public_id,'database'));
        $this->actingAs($worker);
        $component=Livewire::test(SecretariatNotificationBell::class)->assertSee('99+')->assertSeeHtml('aria-expanded="false"')
            ->assertSeeHtml('aria-label="اعلان‌های دبیرخانه، 100 خوانده‌نشده"')->call('toggle')
            ->assertSeeHtml('aria-expanded="true"')->assertSeeHtml('id="secretariat-notifications-popover"')->assertSee('اعلان‌های بیشتر')->assertSet('limit',15);
        $component->call('more')->assertSet('limit',30);
        $component->call('markRead',$worker->notifications()->firstOrFail()->id)
            ->assertSeeHtml('aria-label="اعلان‌های دبیرخانه، 99 خوانده‌نشده"');
        $component->call('close')->assertSet('open',false)->assertSeeHtml('aria-expanded="false"');
        $this->assertSame(99,$worker->unreadNotifications()->count());
    }

}
