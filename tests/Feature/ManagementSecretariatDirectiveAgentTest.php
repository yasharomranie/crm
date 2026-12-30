<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatDirectiveAgent;
use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use App\Filament\Pages\ManagementSecretariatAssistant;
use App\Models\Company;
use App\Models\FormTemplate;
use App\Models\ManagementDirective;
use App\Models\SecretariatAgendaEntry;
use App\Models\SecretariatCommission;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManagementSecretariatDirectiveAgentTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company,SecretariatRole $role,string $name): User
    {
        $user=User::factory()->create(['name'=>$name,'is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        return $user;
    }

    private function say($component,string $message)
    {
        return $component->set('question',$message)->call('ask');
    }

    private function ready(User $actor,Company $company,User $executor): array
    {
        $agent=app(SecretariatDirectiveAgent::class);
        $draft=$agent->begin($actor,$company->id,"دستور ثبت کن برای {$executor->name} که گزارش فروش را آماده کند تا فردا ساعت ۱۶");
        $draft=$agent->advance($actor,$company->id,$draft,'فایل اکسل شامل فروش هر شعبه');
        return $agent->advance($actor,$company->id,$draft,'فوری');
    }

    public function test_directive_is_completed_in_chat_and_only_real_confirmation_creates_exactly_one(): void
    {
        $c=Company::factory()->create();
        $chair=$this->member($c,SecretariatRole::Chair,'مدیر نمونه');
        $worker=$this->member($c,SecretariatRole::Executor,'رضا احمدی');
        Notification::fake();
        $this->actingAs($chair)->get('/admin/management-secretariat-assistant')->assertOk()->assertSee('ثبت دستور با دبیر');
        $p=Livewire::test(ManagementSecretariatAssistant::class);
        $this->say($p,'یه دستور ثبت کن برای رضا احمدی که گزارش فروش را آماده کند تا فردا ساعت ۱۶')->assertSee('معیار تحویل')->assertSee('گزارش فروش را آماده کند');
        $this->assertSame(0,ManagementDirective::count());
        $this->say($p,'فایل اکسل شامل فروش هر شعبه')->assertSee('اولویت دستور');
        $p->call('selectDirectiveOption','priority','urgent')->assertSee('پیش‌نمایش نهایی دستور')->assertSee('تأیید نهایی و ثبت دستور');
        $this->assertSame(0,ManagementDirective::count());
        // A bare yes must not execute. Editing a prepared field still needs confirmation.
        $this->say($p,'بله')->assertSee('با دکمهٔ تأیید نهایی');
        $p->call('editDirectiveField','title')->assertSee('عنوان کوتاه دستور');
        $this->say($p,'گزارش فروش اصلاح‌شده')->assertSee('پیش‌نمایش نهایی دستور')->assertSee('گزارش فروش اصلاح‌شده');
        $p->call('editDirectiveField','confidential');
        $p->call('selectDirectiveOption','confidential','1')->assertSee('محرمانه');
        $this->assertSame(0,ManagementDirective::count());
        $p->call('confirmDirective')->assertSee('دستور واقعاً صادر شد')->assertSee('مشاهده دستور و تاریخچه');
        $d=ManagementDirective::sole();
        $this->assertSame($worker->id,$d->assigned_to);
        $this->assertSame($chair->id,$d->issued_by);
        $this->assertSame('گزارش فروش اصلاح‌شده',$d->title);
        $this->assertSame('فایل اکسل شامل فروش هر شعبه',$d->expected_result);
        $this->assertSame('urgent',$d->priority);
        $this->assertTrue($d->confidential);
        $this->assertSame(ManagementDirectiveStatus::Issued,$d->status);
        $this->assertSame(now('Asia/Tehran')->addDay()->setTime(16,0,0)->format('Y-m-d H:i'),$d->due_at->timezone('Asia/Tehran')->format('Y-m-d H:i'));
        $this->assertSame(1,$d->events()->where('event_type','issued')->count());
        $this->assertSame(1,ManagementDirective::count());
        Livewire::test(ManagementSecretariatAssistant::class)->assertSee('دستور ثبت شده است')->assertSee($d->public_id)->assertSee('معیار تحویل این کار است');
        $this->assertSame(1,ManagementDirective::count());
        Notification::assertNothingSent();
        $this->actingAs($worker)->get('/admin/management-secretariat-dashboard?directive='.$d->public_id)->assertOk()->assertSee($d->title);
    }

    public function test_resume_and_cancel_in_same_session_and_do_not_replay_executable_history(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$this->member($c,SecretariatRole::Executor,'نیرو');
        $this->actingAs($chair);
        $p=Livewire::test(ManagementSecretariatAssistant::class)->call('startDirective')->assertSee('عنوان کوتاه');
        $this->say($p,'بازبینی تجهیزات')->assertSee('شرح کار را بنویسید');
        $resumed=Livewire::test(ManagementSecretariatAssistant::class)->assertSee('بازبینی تجهیزات')->assertSee('پیش‌نویس دستور');
        $resumed->call('cancelDirective')->assertSee('پیش‌نویس دستور لغو شد');
        $resumed->call('revisit',0)->assertSee('خودکار تکرار نمی‌شود');
        $this->assertSame(0,ManagementDirective::count());
    }

    public function test_company_and_role_permission_are_rechecked_and_foreign_choices_not_exposed(): void
    {
        $c=Company::factory()->create();$other=Company::factory()->create();
        $chair=$this->member($c,SecretariatRole::Chair,'مدیر');
        $worker=$this->member($c,SecretariatRole::Executor,'کارمند');
        $foreign=$this->member($other,SecretariatRole::Executor,'محرمانه بیرون');
        $agent=app(SecretariatDirectiveAgent::class);
        $this->assertArrayNotHasKey($foreign->id,$agent->choices($chair,$c->id,'assigned_to'));
        $this->assertArrayNotHasKey($chair->id,$agent->choices($chair,$c->id,'assigned_to'));
        $draft=$this->ready($chair,$c,$worker);
        $this->assertSame('ready',$agent->stage($draft));
        $this->actingAs($worker);
        $p=Livewire::test(ManagementSecretariatAssistant::class)->assertDontSee('ثبت دستور با دبیر');
        $this->say($p,'دستور ثبت کن')->assertSee('مجوز صفحه ثبت و نقش صادرکننده');
        $this->assertSame(0,ManagementDirective::count());
        SecretariatMembership::where('user_id',$chair->id)->where('company_id',$c->id)->update(['is_active'=>false]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $agent->execute($chair,$c->id,$draft);
    }

    public function test_directive_create_permission_is_required_even_for_chair(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');
        $role=Role::findOrCreate('secretariat-chat-readonly');
        $role->givePermissionTo(Permission::findOrCreate('management-secretariat-assistant.access'));
        $chair->assignRole($role);
        $this->actingAs($chair);
        $this->assertFalse(app(SecretariatDirectiveAgent::class)->allowed($chair,$c->id));
        $p=Livewire::test(ManagementSecretariatAssistant::class)->assertDontSee('ثبت دستور با دبیر');
        $this->say($p,'ثبت دستور')->assertSee('هیچ دستوری ثبت نشد');
        $this->assertSame(0,ManagementDirective::count());
    }

    public function test_duplicate_names_and_past_deadlines_require_clarification_and_stale_target_cannot_commit(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');
        $one=$this->member($c,SecretariatRole::Executor,'علی محمدی');$two=$this->member($c,SecretariatRole::Executor,'علی محمدی');
        $agent=app(SecretariatDirectiveAgent::class);
        $draft=$agent->begin($chair,$c->id,'دستور ثبت کن؛ عنوان: گزارش؛ شرح: تهیه خروجی؛ معیار تحویل: فایل؛ مسیر: مستقیم؛ مسئول: علی محمدی؛ مهلت: فردا؛ اولویت: مهم');
        $this->assertSame('assigned_to',$agent->stage($draft));
        $draft=$agent->choose($chair,$c->id,$draft,'assigned_to',(string)$two->id);
        $this->assertSame('due_at',$agent->stage($draft));
        $draft=$agent->advance($chair,$c->id,$draft,'۱۴۰۰/۰۱/۰۱ ساعت ۱۲');
        $this->assertSame('due_at',$agent->stage($draft));
        $draft=$agent->advance($chair,$c->id,$draft,'فردا ساعت ۰۹:۳۰');
        $this->assertSame('ready',$agent->stage($draft));
        $this->assertSame($two->id,$draft['values']['assigned_to']);
        $two->update(['is_active'=>false]);
        try {$agent->execute($chair,$c->id,$draft);$this->fail('Stale target created');}
        catch(ValidationException $error){$this->assertArrayHasKey('assigned_to',$error->errors());}
        $this->assertSame(0,ManagementDirective::count());
        $this->assertNotSame($one->id,$draft['values']['assigned_to']);
    }

    public function test_commission_queue_is_atomic_and_retry_is_idempotent(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');
        $template=FormTemplate::factory()->create(['is_active'=>true,'workflow_definition_id'=>null]);
        $commission=SecretariatCommission::forceCreate(['company_id'=>$c->id,'form_template_id'=>$template->id,'name'=>'تله‌کابین','is_active'=>true]);
        $agent=app(SecretariatDirectiveAgent::class);
        $draft=$agent->begin($chair,$c->id,'ثبت دستور؛ عنوان: بررسی ایمنی؛ شرح: بررسی تجهیزات؛ معیار تحویل: صورت‌جلسه؛ مسیر: کمیسیون؛ کمیسیون: تله کابین؛ اولویت: مهم');
        $this->assertSame('due_at',$agent->stage($draft));
        $draft=$agent->advance($chair,$c->id,$draft,'موعد را کمیسیون تعیین کند');
        $this->assertSame('ready',$agent->stage($draft));
        $this->assertSame(0,ManagementDirective::count());
        $commission->forceFill(['is_active'=>false])->save();
        try {$agent->execute($chair,$c->id,$draft);$this->fail('Disabled commission executed');}
        catch(ValidationException $error){$this->assertArrayHasKey('commission_id',$error->errors());}
        $this->assertSame(0,ManagementDirective::count());
        $commission->forceFill(['is_active'=>true])->save();
        $one=$agent->execute($chair,$c->id,$draft);$two=$agent->execute($chair,$c->id,$draft);
        $this->assertSame($one->id,$two->id);
        $this->assertSame(1,ManagementDirective::count());
        $this->assertSame(1,SecretariatAgendaEntry::count());
        $this->assertSame($commission->id,SecretariatAgendaEntry::sole()->commission_id);
        $this->assertSame(ManagementDirectiveStatus::AwaitingCommission,$one->status);
        $this->assertNull($one->assigned_to);
    }

    public function test_revision_a_different_tab_cannot_confirm_changed_preview(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $this->actingAs($chair);
        $p=Livewire::test(ManagementSecretariatAssistant::class);
        $this->say($p,'ثبت دستور؛ عنوان: دستور اول؛ شرح: شرح کار؛ معیار تحویل: خروجی؛ مسیر: مستقیم؛ مسئول: مسئول؛ مهلت: فردا ساعت ۱۶؛ اولویت: مهم')->assertSee('پیش‌نمایش نهایی دستور');
        $other=Livewire::test(ManagementSecretariatAssistant::class);
        $other->call('editDirectiveField','title');
        $this->say($other,'دستور دوم')->assertSee('پیش‌نمایش نهایی دستور');
        $p->call('confirmDirective')->assertHasErrors('question');
        $this->assertSame(0,ManagementDirective::count());
        $other->call('confirmDirective')->assertSee('دستور واقعاً صادر شد');
        $this->assertSame('دستور دوم',ManagementDirective::sole()->title);
    }

    public function test_invalid_correction_never_leaves_old_ready_preview_issuable(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');$worker=$this->member($c,SecretariatRole::Executor,'مسئول');
        $this->actingAs($chair);
        $agent=app(SecretariatDirectiveAgent::class);
        $draft=$this->ready($chair,$c,$worker);
        $this->assertSame('ready',$agent->stage($draft));
        $draft=$agent->advance($chair,$c->id,$draft,'اصلاح مسئول: نام غیرمجاز');
        $this->assertSame('assigned_to',$agent->stage($draft));
        $draft=$agent->advance($chair,$c->id,$draft,'اصلاح عنوان: گزارش تازه');
        $this->assertSame('assigned_to',$agent->stage($draft));
        $draft=$agent->choose($chair,$c->id,$draft,'assigned_to',(string)$worker->id);
        $this->assertSame('ready',$agent->stage($draft));
        $this->assertSame(0,ManagementDirective::count());
    }

    public function test_long_instruction_accepted_without_expanding_read_report_limit(): void
    {
        $c=Company::factory()->create();$chair=$this->member($c,SecretariatRole::Chair,'مدیر');
        $this->actingAs($chair);
        $p=Livewire::test(ManagementSecretariatAssistant::class)->call('startDirective');
        $this->say($p,'گزارش جامع');
        $detail=str_repeat('جزئیات دقیق گزارش، ',45);
        $this->assertGreaterThan(500,mb_strlen($detail));
        $this->say($p,$detail)->assertSee('معیار تحویل این کار است');
        $p->call('cancelDirective');
        $this->say($p,str_repeat('وضعیت گزارش ',60))->assertHasErrors('question');
        $this->assertSame(0,ManagementDirective::count());
    }

    public function test_read_or_negative_commands_do_not_start_a_create_draft(): void
    {
        $agent=app(SecretariatDirectiveAgent::class);
        foreach (['چطور دستور ثبت کنم؟','دستور ثبت نکن','کارهای معوق رو بگو','گزارش روزانه بده','آیا دستور ثبت شده؟'] as $s) $this->assertFalse($agent->recognizes($s),$s);
        foreach (['یک دستور ثبت کن','ثبت دستور','یه دستور جدید ایجاد کن','به رضا احمدی دستور بده'] as $s) $this->assertTrue($agent->recognizes($s),$s);
    }

    public function test_natural_delegation_opens_confirmable_draft_without_contacting_employee(): void
    {
        $c=Company::factory()->create();
        $chair=$this->member($c,SecretariatRole::Chair,'مدیر');
        $worker=$this->member($c,SecretariatRole::Executor,'رضا احمدی');
        Notification::fake();
        $this->actingAs($chair);
        $p=Livewire::test(ManagementSecretariatAssistant::class);
        $this->say($p,'به رضا احمدی بگو گزارش فروش را آماده کند تا فردا ساعت ۱۶')
            ->assertSee('برداشت من واگذاری یک دستور است')->assertSee('معیار تحویل')->assertSee('گزارش فروش را آماده کند');
        $this->assertSame(0,ManagementDirective::count());
        $this->say($p,'فایل اکسل فروش شعبه ها')->assertSee('اولویت دستور');
        $p->call('selectDirectiveOption','priority','urgent')->assertSee('تأیید نهایی و ثبت دستور');
        $this->assertSame(0,ManagementDirective::count());
        $p->call('confirmDirective')->assertSee('دستور واقعاً صادر شد');
        $this->assertSame($worker->id,ManagementDirective::sole()->assigned_to);
        Notification::assertNothingSent();
        $this->assertSame('دستور ثبت کن برای رضا احمدی که گزارش فروش',app(SecretariatDirectiveAgent::class)->canonicalAssignment('گزارش فروش رو به رضا احمدی بسپار'));
    }

    public function test_natural_assignment_never_converts_question_negation_or_external_channel(): void
    {
        $agent=app(SecretariatDirectiveAgent::class);
        foreach (['به رضا احمدی بگو وضعیت کار چیست؟','به رضا احمدی بگو پیامک بفرست','به رضا احمدی نگو این کار را انجام دهد','به رضا احمدی بگو در بله گزارش بده','نمی خوام به رضا احمدی بگو گزارش بده'] as $message) {
            $this->assertNull($agent->canonicalAssignment($message),$message);
        }
    }
}
