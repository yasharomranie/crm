<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveExtras;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Enums\ManagementDirectiveStatus as Status;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManagementSecretariatExtrasTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, SecretariatRole $role): User
    {
        $user=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        return $user;
    }

    public function test_private_evidence_checklist_and_minimal_subtask_scope_and_lifecycle(): void
    {
        Storage::fake('local');
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $child=$this->member($company,SecretariatRole::Executor);
        $stranger=$this->member($company,SecretariatRole::Executor);
        $creator=app(DirectiveCreator::class);
        $flow=app(DirectiveWorkflow::class);
        $extras=app(DirectiveExtras::class);
        $directive=$creator->create($chair,['company_id'=>$company->id,'title'=>'دستور محرمانه مصنوعی','description'=>'شرح','expected_result'=>'مدرک','priority'=>'normal','confidential'=>true]);
        $this->assertSame(Status::Draft,$directive->status);
        $directive=$flow->issueDraft($chair,$directive,$worker->id,now()->addDay()->toDateTimeString());
        $directive=$flow->receive($worker,$directive);
        $directive=$flow->start($worker,$directive);
        $check=$extras->addWorkItem($chair,$directive,['title'=>'بررسی','kind'=>'checklist']);
        $sub=$extras->addWorkItem($chair,$directive,['title'=>'زیرکار مصنوعی','kind'=>'subtask','assigned_to'=>$child->id,'due_at'=>now()->addHours(3)->toDateTimeString()]);
        $this->assertSame([$sub->id],$extras->mySubtasks($child)->pluck('id')->all());
        $this->assertSame(0,$extras->mySubtasks($stranger)->count());
        try { $extras->completeWorkItem($stranger,$sub->id,'تلاش غیرمجاز'); $this->fail(); } catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        try { $flow->submit($worker,$directive,'تکمیل'); $this->fail(); } catch(ValidationException $e){$this->assertArrayHasKey('note',$e->errors());}
        $extras->completeWorkItem($worker,$check->id);
        $extras->completeWorkItem($child,$sub->id,'زیرکار انجام شد');
        $extras->completeWorkItem($child,$sub->id,'دوباره');
        $this->assertSame(2,$directive->events()->where('event_type','work_item_completed')->count());

        $file=$extras->upload($worker,$directive,UploadedFile::fake()->createWithContent('evidence.txt','synthetic evidence'));
        Storage::disk('local')->assertExists($file->file_path);
        $this->actingAs($worker)->get(route('management-secretariat.attachments.show',['attachment'=>$file->id]))->assertOk();
        $this->actingAs($child)->get(route('management-secretariat.attachments.show',['attachment'=>$file->id]))->assertNotFound();
        $this->actingAs($stranger)->get(route('management-secretariat.attachments.show',['attachment'=>$file->id]))->assertNotFound();

        $directive=$flow->submit($worker,$directive,'نتیجه مستند');
        $directive=$flow->review($chair,$directive,true,'تأیید مدیر');
        $this->assertSame(Status::Closed,$directive->status);
        $directive=$flow->reopen($chair,$directive,now()->addDays(2)->toDateTimeString(),'بازبینی مجدد');
        $this->assertSame(Status::Issued,$directive->status);
        $directive=$flow->reassign($chair,$directive,$child->id,'مسئول جدید');
        $this->assertSame($child->id,$directive->assigned_to);
        $directive=$flow->cancel($chair,$directive,'لغو مستند');
        $this->assertSame(Status::Cancelled,$directive->status);
    }
}
