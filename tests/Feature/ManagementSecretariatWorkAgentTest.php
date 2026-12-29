<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Domain\ManagementSecretariat\SecretariatWorkAgent;
use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use App\Filament\Pages\ManagementSecretariatAssistant;
use App\Models\Company;
use App\Models\ManagementDirective;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ManagementSecretariatWorkAgentTest extends TestCase
{
    use RefreshDatabase;
    private function member(Company $c,SecretariatRole $role,string $name): User
    {
        $u=User::factory()->create(['name'=>$name,'is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$c->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        return $u;
    }
    private function directive(Company $c,User $chair,User $worker,string $title,bool $start=true): ManagementDirective
    {
        $r=app(DirectiveCreator::class)->create($chair,['company_id'=>$c->id,'assigned_to'=>$worker->id,'title'=>$title,'description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),'priority'=>'normal'],true);
        if($start) {
            app(DirectiveWorkflow::class)->receive($worker,$r);
            return app(DirectiveWorkflow::class)->start($worker,$r);
        }
        return $r;
    }
    private function say($component,string $question) {return $component->set('question',$question)->call('ask');}
    public function test_worker_progress_and_blocker_are_real_after_confirmation_only(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $record=$this->directive($c,$chair,$worker,'گزارش تجهیزات');
        Notification::fake();
        $this->actingAs($worker)->get('/admin/management-secretariat-assistant')->assertOk()->assertSee('گزارش پیشرفت دستور: عنوان دقیق');
        $p=Livewire::test(ManagementSecretariatAssistant::class);
        $this->say($p,'گزارش پیشرفت دستور: گزارش تجهیزات')->assertSee('درصد پیشرفت واقعی');
        $this->say($p,'۱۰۰')->assertSee('۰ تا ۹۹');
        $this->say($p,'۴۵ درصد')->assertSee('شرح مستند');
        $this->say($p,'تجهیزات اول بررسی شد.')->assertSee('تأیید و ثبت عملیات کارتابل');
        $this->assertSame(0,$record->fresh()->progress);
        $this->say($p,'بله')->assertSee('دکمه تأیید نهایی');
        $p->call('editWorkField','progress');
        $this->say($p,'۵۵')->assertSee('تأیید و ثبت عملیات کارتابل');
        $this->assertSame(0,$record->events()->where('event_type','progress_reported')->count());
        $p->call('confirmWork')->assertSee('گزارش پیشرفت و درصد انجام در تاریخچه دستور ثبت شد');
        $this->assertSame(55,$record->fresh()->progress);
        $this->assertSame(ManagementDirectiveStatus::InProgress,$record->fresh()->status);
        $this->assertSame(1,$record->events()->where('event_type','progress_reported')->count());
        $this->assertSame('تجهیزات اول بررسی شد.',$record->events()->where('event_type','progress_reported')->sole()->note);
        $this->say($p,'گزارش مانع دستور: گزارش تجهیزات؛ درصد: ۵۵؛ گزارش: منتظر قطعه هستیم')->assertSee('تأیید و ثبت عملیات کارتابل');
        $this->assertSame(ManagementDirectiveStatus::InProgress,$record->fresh()->status);
        $p->call('confirmWork')->assertSee('دستور در وضعیت دارای مانع قرار گرفت');
        $this->assertSame(ManagementDirectiveStatus::Blocked,$record->fresh()->status);
        $this->assertSame(1,$record->events()->where('event_type','blocker_reported')->count());
        Notification::assertNothingSent();
    }

    public function test_extension_records_request_not_due_change_and_retry_is_idempotent(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $record=$this->directive($c,$chair,$worker,'گزارش مالی');
        $old=$record->due_at->toIso8601String();
        $agent=app(SecretariatWorkAgent::class);
        $request=$agent->request('درخواست تمدید دستور: گزارش مالی؛ موعد: پس فردا ساعت ۱۶؛ دلیل: انتظار برای فایل');
        $draft=$agent->begin($worker,$c->id,$request);
        $this->assertSame('ready',$agent->stage($draft));
        $this->assertSame(0,$record->events()->where('event_type','extension_requested')->count());
        $result=$agent->execute($worker,$c->id,$draft);$again=$agent->execute($worker,$c->id,$draft);
        $this->assertTrue($result['created']);$this->assertFalse($again['created']);
        $event=$record->events()->where('event_type','extension_requested')->sole();
        $this->assertSame($draft['id'],$event->metadata['agent_operation_id']);
        $this->assertSame($draft['values']['due_at'],$event->metadata['requested_due_at']);
        $this->assertSame($old,$record->fresh()->due_at->toIso8601String());
    }

    public function test_extension_invalid_due_and_cancellation_do_not_write(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $r=$this->directive($c,$chair,$worker,'گزارش مالی');
        $this->actingAs($worker);
        $p=Livewire::test(ManagementSecretariatAssistant::class);
        $this->say($p,'درخواست تمدید دستور: گزارش مالی')->assertSee('مهلت پیشنهادی جدید');
        $this->say($p,'امروز ساعت ۰۰:۰۰')->assertSee('بعد از مهلت فعلی');
        $this->say($p,'پس فردا')->assertSee('ساعت دقیق موعد پیشنهادی');
        $this->say($p,'۱۷:۳۰')->assertSee('علت درخواست تمدید');
        $this->say($p,'تأخیر دریافت داده')->assertSee('تأیید و ثبت عملیات کارتابل');
        Livewire::test(ManagementSecretariatAssistant::class)->assertSee('تأیید و ثبت عملیات کارتابل')->call('cancelWork')->assertSee('هیچ گزارش یا تمدیدی ثبت نشد');
        $this->assertSame(0,$r->events()->where('event_type','extension_requested')->count());
    }

    public function test_foreign_or_unstarted_or_manager_record_never_has_executable_progress_option(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');$other=$this->member($c,SecretariatRole::Executor,'دیگری');
        $a=$this->directive($c,$chair,$worker,'دستور خود',false);
        $b=$this->directive($c,$chair,$other,'دستور دیگر');
        $agent=app(SecretariatWorkAgent::class);
        foreach([[$worker,$a],[$worker,$b],[$chair,$b]] as [$actor,$directive]) {
            $draft=$agent->begin($actor,$c->id,$agent->request('گزارش پیشرفت دستور: '.$directive->public_id));
            $this->assertSame('target',$agent->stage($draft));
            $this->assertCount(0,$agent->candidates($actor,$c->id,$draft));
        }
        $this->assertSame(0,$b->events()->where('event_type','progress_reported')->count());
    }

    public function test_duplicate_names_stale_preview_and_reassignment_are_refused(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');$other=$this->member($c,SecretariatRole::Executor,'دیگری');
        $a=$this->directive($c,$chair,$worker,'گزارش تجهیزات');$b=$this->directive($c,$chair,$worker,'گزارش تجهیزات');
        $agent=app(SecretariatWorkAgent::class);
        $draft=$agent->begin($worker,$c->id,$agent->request('گزارش پیشرفت دستور: گزارش تجهیزات؛ درصد: ۱۰؛ گزارش: تست'));
        $this->assertSame('target',$agent->stage($draft));$this->assertCount(2,$agent->candidates($worker,$c->id,$draft));
        $draft=$agent->choose($worker,$c->id,$draft,$b->public_id);
        $this->assertSame('ready',$agent->stage($draft));
        app(DirectiveWorkflow::class)->report($worker,$b,'گزارش دیگری',15);
        $this->assertTrue($agent->stale($b->fresh(),$draft));
        try{$agent->execute($worker,$c->id,$draft);$this->fail('Stale action executed');}catch(ValidationException $e){$this->assertArrayHasKey('question',$e->errors());}
        $this->assertSame(15,$b->fresh()->progress);
        $this->assertSame(0,$a->fresh()->progress);
        $draft=$agent->begin($worker,$c->id,$agent->request('گزارش پیشرفت دستور: '.$b->public_id.'؛ درصد: ۲۵؛ گزارش: مرحله دوم'));
        app(DirectiveWorkflow::class)->reassign($chair,$b,$other->id,'تغییر مسئول');
        try{$agent->execute($worker,$c->id,$draft);$this->fail('Reassigned action executed');}
        catch(\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(1,$b->events()->where('event_type','progress_reported')->count());}
    }

    public function test_stale_tab_and_changed_work_preview_are_not_applied(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $record=$this->directive($c,$chair,$worker,'گزارش راهبری');
        $this->actingAs($worker);
        $p=Livewire::test(ManagementSecretariatAssistant::class);
        $this->say($p,'گزارش پیشرفت دستور: گزارش راهبری؛ درصد: ۳۰؛ گزارش: مرحله اول')->assertSee('تأیید و ثبت عملیات کارتابل');
        $other=Livewire::test(ManagementSecretariatAssistant::class)->call('editWorkField','progress');
        $this->say($other,'۴۰')->assertSee('تأیید و ثبت عملیات کارتابل');
        $p->call('confirmWork')->assertHasErrors('question');
        $this->assertSame(0,$record->fresh()->progress);
        $other->call('confirmWork')->assertSee('گزارش پیشرفت و درصد انجام در تاریخچه دستور ثبت شد');
        $this->assertSame(40,$record->fresh()->progress);
    }

    public function test_quick_work_intent_requires_explicit_target_and_shows_only_own_work(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');$other=$this->member($c,SecretariatRole::Executor,'دیگری');
        $own=$this->directive($c,$chair,$worker,'دستور خود');
        $foreign=$this->directive($c,$chair,$other,'دستور دیگر');
        $this->actingAs($worker);
        $p=Livewire::test(ManagementSecretariatAssistant::class)->call('startWorkAction','progress')
            ->assertSee($own->public_id)->assertDontSee($foreign->public_id)->assertDontSee('تأیید و ثبت عملیات کارتابل');
        $p->call('chooseWorkDirective',$own->public_id)->assertSee('درصد پیشرفت واقعی');
        $this->assertSame(0,$own->fresh()->progress);
    }

    public function test_invalid_correction_never_leaves_old_work_preview_issuable(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $record=$this->directive($c,$chair,$worker,'گزارش کاری');
        $agent=app(SecretariatWorkAgent::class);
        $draft=$agent->begin($worker,$c->id,$agent->request('گزارش پیشرفت دستور: گزارش کاری؛ درصد: ۳۰؛ گزارش: مرحله اول'));
        $this->assertSame('ready',$agent->stage($draft));
        $draft=$agent->advance($worker,$c->id,$draft,'اصلاح درصد: ۱۲۱');
        $this->assertSame('progress',$agent->stage($draft));
        $draft=$agent->advance($worker,$c->id,$draft,'اصلاح گزارش: متن جدید');
        $this->assertSame('progress',$agent->stage($draft));
        $draft=$agent->advance($worker,$c->id,$draft,'۱۵ درصد');
        $this->assertSame('ready',$agent->stage($draft));
        $this->assertSame(0,$record->fresh()->progress);
    }
}
