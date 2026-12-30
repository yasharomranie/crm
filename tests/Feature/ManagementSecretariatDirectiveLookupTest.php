<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\SecretariatDirectiveLookup;
use App\Enums\SecretariatRole;
use App\Filament\Pages\ManagementSecretariatAssistant;
use App\Models\Company;
use App\Models\ManagementDirective;
use App\Models\SecretariatMembership;
use App\Models\SecretariatNotificationSetting;
use App\Models\User;
use App\Notifications\SecretariatDirectiveReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ManagementSecretariatDirectiveLookupTest extends TestCase
{
    use RefreshDatabase;
    private function member(Company $c,SecretariatRole $role,string $name): User
    {
        $u=User::factory()->create(['name'=>$name,'is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$c->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        return $u;
    }
    private function directive(Company $c,User $chair,User $worker,string $title,bool $confidential=false): ManagementDirective
    {
        return app(DirectiveCreator::class)->create($chair,['company_id'=>$c->id,'assigned_to'=>$worker->id,'title'=>$title,'description'=>'شرح نمونه','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),'priority'=>'normal','confidential'=>$confidential],true);
    }
    public function test_specific_status_uses_current_scope_and_real_evidence(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');
        $worker=$this->member($c,SecretariatRole::Executor,'مسئول');$other=$this->member($c,SecretariatRole::Executor,'دیگری');
        $own=$this->directive($c,$chair,$worker,'گزارش فروش');
        $foreign=$this->directive($c,$chair,$other,'دستور محرمانه',true);
        $this->actingAs($worker);
        $p=Livewire::test(ManagementSecretariatAssistant::class);
        $p->set('question','وضعیت دستور: گزارش فروش')->call('ask')->assertSee('وضعیت فعلی این دستور')->assertSee('منتظر دریافت')->assertSee($own->public_id)->assertDontSee($foreign->public_id);
        $p->set('question','وضعیت دستور '.$foreign->public_id)->call('ask')->assertSee('دستور منطبق و قابل مشاهده در این سازمان پیدا نشد')->assertDontSee('شناسه: '.$foreign->public_id);
        $this->assertSame(2,ManagementDirective::count());
    }

    public function test_ambiguous_followup_only_executes_selected_internal_preview_and_never_automatically(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');
        $one=$this->member($c,SecretariatRole::Executor,'اولی');$two=$this->member($c,SecretariatRole::Executor,'دومی');
        $a=$this->directive($c,$chair,$one,'بررسی تجهیزات');$b=$this->directive($c,$chair,$two,'بررسی تجهیزات');
        SecretariatNotificationSetting::forceCreate(['company_id'=>$c->id,'is_enabled'=>true,'database_enabled'=>true,'quiet_ends_at'=>'00:00','quiet_starts_at'=>'23:59','working_days'=>[0,1,2,3,4,5,6]]);
        Notification::fake();
        $this->actingAs($chair);
        $p=Livewire::test(ManagementSecretariatAssistant::class)->set('question','پیگیری دستور: بررسی تجهیزات')->call('ask')->assertSee('چند دستور با این عنوان')->assertSee($a->public_id)->assertSee($b->public_id);
        Notification::assertNothingSent();
        $p->call('chooseTargetDirective',$b->public_id)->assertSee('پیش‌نمایش پیگیری داخلی')->assertSee('دومی');
        Notification::assertNothingSent();
        $p->call('confirmFollowup')->assertSee('درخواست پیگیری در کارتابل مسئول ثبت شد');
        Notification::assertSentToTimes($two,SecretariatDirectiveReminder::class,1);
        Notification::assertNotSentTo($one,SecretariatDirectiveReminder::class);
        $p->call('prepareTargetFollowup')->call('confirmFollowup')->assertSee('ارسال تکراری انجام نشد');
        Notification::assertSentToTimes($two,SecretariatDirectiveReminder::class,1);
        $this->assertSame(1,$b->events()->where('event_type','manual_followup_requested')->count());
        $this->assertSame(0,$a->events()->where('event_type','manual_followup_requested')->count());
    }

    public function test_lookup_exact_title_normalization_and_uuid_do_not_match_outside_company(): void
    {
        $c=Company::factory()->create();$other=Company::factory()->create();
        $chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $otherChair=$this->member($other,SecretariatRole::Chair,'مدیر بیرون');$otherWorker=$this->member($other,SecretariatRole::Executor,'مسئول بیرون');
        $a=$this->directive($c,$chair,$worker,'گزارش تله‌کابین');$b=$this->directive($other,$otherChair,$otherWorker,'گزارش تله کابین');
        $lookup=app(SecretariatDirectiveLookup::class);
        $this->assertSame([$a->public_id],$lookup->find($chair,$c->id,'گزارش تله کابین')->pluck('public_id')->all());
        $this->assertCount(0,$lookup->find($chair,$c->id,$b->public_id));
        $this->assertCount(0,$lookup->find($chair,$c->id,'%'));
        $this->assertNull($lookup->request('چه دستورهایی معوق‌اند؟'));
        $this->assertNull($lookup->request('پیگیری دستور: نمونه؛ پیامک بفرست'));
        $this->assertSame('status',$lookup->request('وضعیت دستور «گزارش فروش» چیست؟')['mode']);
    }

    public function test_context_persists_across_sessions_and_never_automatically_sends_followup(): void
    {
        $c=Company::factory()->create();
        $chair=$this->member($c,SecretariatRole::Chair,'مدیر');
        $worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $own=$this->directive($c,$chair,$worker,'دستور نمونه حافظه');
        SecretariatNotificationSetting::forceCreate(['company_id'=>$c->id,'is_enabled'=>true,'database_enabled'=>true,'quiet_ends_at'=>'00:00','quiet_starts_at'=>'23:59','working_days'=>[0,1,2,3,4,5,6]]);
        Notification::fake();
        $this->actingAs($chair);
        Livewire::test(ManagementSecretariatAssistant::class)->set('question','وضعیت دستور: دستور نمونه حافظه')->call('ask')->assertSee($own->public_id);
        $this->assertDatabaseHas('secretariat_directive_contexts',['user_id'=>$chair->id,'company_id'=>$c->id,'directive_id'=>$own->id]);
        session()->flush();
        $this->actingAs($chair);
        $p=Livewire::test(ManagementSecretariatAssistant::class)->set('question','همون کار چی شد؟')->call('ask')->assertSee($own->public_id);
        $p->set('question','همون دستور رو پیگیری کن')->call('ask')->assertSee('پیش‌نمایش پیگیری داخلی');
        Notification::assertNothingSent();
        $this->assertSame(0,$own->events()->where('event_type','manual_followup_requested')->count());
        $p->call('newConversation');
        $this->assertDatabaseMissing('secretariat_directive_contexts',['user_id'=>$chair->id,'company_id'=>$c->id]);
        $p->set('question','همون کار چی شد؟')->call('ask')->assertSee('مرجع مشخص و قابل مشاهده‌ای');
    }

    public function test_recent_reference_is_separated_by_organization_user_expiry_and_current_permissions(): void
    {
        $c=Company::factory()->create();$other=Company::factory()->create();
        $chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');$new=$this->member($c,SecretariatRole::Executor,'دیگری');
        SecretariatMembership::forceCreate(['company_id'=>$other->id,'user_id'=>$worker->id,'role'=>SecretariatRole::Executor,'is_active'=>true]);
        $own=$this->directive($c,$chair,$worker,'دستور محرمانه',true);
        $memory=app(\App\Domain\ManagementSecretariat\SecretariatDirectiveContext::class);
        $memory->remember($worker,$c->id,$own->public_id);
        $this->assertSame($own->public_id,$memory->current($worker,$c->id));
        $this->assertNull($memory->current($worker,$other->id));
        $this->assertNull($memory->current($new,$c->id));
        $memory->remember($new,$c->id,$own->public_id);
        $this->assertNull($memory->current($new,$c->id));
        $this->travel(8)->days();
        $this->assertSame(1,$memory->pruneExpired());
        $this->assertNull($memory->current($worker,$c->id));
        $this->travelBack();
        $memory->remember($worker,$c->id,$own->public_id);
        app(\App\Domain\ManagementSecretariat\DirectiveWorkflow::class)->reassign($chair,$own,$new->id,'تغییر مسئول');
        $this->assertNull($memory->current($worker,$c->id));
        $this->assertDatabaseMissing('secretariat_directive_contexts',['user_id'=>$worker->id,'company_id'=>$c->id]);
    }

    public function test_ambiguous_lookup_does_not_leave_an_old_reference_for_pronouns(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $a=$this->directive($c,$chair,$worker,'تنها');
        $b=$this->directive($c,$chair,$worker,'مشترک');$d=$this->directive($c,$chair,$worker,'مشترک');
        $this->actingAs($chair);
        $p=Livewire::test(ManagementSecretariatAssistant::class)->set('question','وضعیت دستور: تنها')->call('ask')->assertSee($a->public_id);
        $p->set('question','وضعیت دستور: مشترک')->call('ask')->assertSee('چند دستور با این عنوان');
        $p->set('question','وضعیت همون دستور')->call('ask')->assertSee('مرجع مشخص و قابل مشاهده‌ای');
    }
}
