<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveDates;
use App\Domain\ManagementSecretariat\DirectiveTaskLink;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use App\Enums\TaskStatus;
use App\Models\Company;
use App\Models\Department;
use App\Models\SecretariatMembership;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\Jalalian;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManagementSecretariatTaskLinkTest extends TestCase
{
    use RefreshDatabase;
    public function test_existing_manual_task_is_linked_without_duplication_or_automatic_manager_closure(): void
    {
        $company=Company::factory()->create();
        $dept=Department::factory()->create(['company_id'=>$company->id]);
        $chair=User::factory()->create(['is_active'=>true]);
        $worker=User::factory()->create(['is_active'=>true]);
        foreach([[$chair,SecretariatRole::Chair],[$worker,SecretariatRole::Executor]] as [$u,$role]){
            SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        }
        $data=['company_id'=>$company->id,'department_id'=>$dept->id,'assigned_to'=>$worker->id,'title'=>'دستور آزمایشی','description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),'priority'=>'normal'];
        $creator=app(DirectiveCreator::class);
        $d=$creator->create($chair,$data,true);
        $private=$creator->create($chair,$data+['confidential'=>true],true);
        $task=Task::factory()->create(['assigned_to'=>$worker->id,'assigned_by'=>$chair->id,'department_id'=>$dept->id,'title'=>'تسک موجود مستقل']);
        $link=app(DirectiveTaskLink::class);
        $link->link($chair,$d,$task->id,'این تسک از قبل موجود است.');
        $this->assertSame(1,Task::count());
        $this->assertSame($task->id,$d->fresh()->task_id);
        $this->assertSame('تسک موجود مستقل',$task->fresh()->title);
        try {$link->link($chair,$private,$task->id,'خصوصی');$this->fail('private link must be denied');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $flow=app(DirectiveWorkflow::class);$d=$flow->receive($worker,$d);$d=$flow->start($worker,$d);
        try {$flow->submit($worker,$d,'نهایی');$this->fail('linked task not finished');}catch(ValidationException){}
        $task->update(['status'=>TaskStatus::Done,'completed_at'=>now()]);
        $this->assertSame(ManagementDirectiveStatus::InProgress,$d->fresh()->status);
        $d=$flow->submit($worker,$d,'نهایی');
        $this->assertSame(ManagementDirectiveStatus::AwaitingReview,$d->status);
        $this->assertSame(ManagementDirectiveStatus::Closed,$flow->review($chair,$d,true,'تأیید')->status);
    }
    public function test_jalali_date_parses_persian_digits_and_rejects_bad_time(): void
    {
        $date=Carbon::parse('2026-12-28 12:30:00','Asia/Tehran');
        $jalali=Jalalian::fromCarbon($date)->format('Y/m/d').' 12:30';
        $persian=strtr($jalali,['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
        $this->assertSame($date->toIso8601String(),DirectiveDates::parse($persian));
        $this->expectException(ValidationException::class);
        DirectiveDates::parse('۱۴۰۵/۱۰/۰۷ ۲۵:۹۰');
    }
}
