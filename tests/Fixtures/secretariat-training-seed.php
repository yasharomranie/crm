<?php

use App\Domain\ManagementSecretariat\CommissionAgenda;
use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveExtras;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Domain\ManagementSecretariat\SecretariatBaleBinding;
use App\Domain\ManagementSecretariat\SecretariatReportScheduler;
use App\Domain\ManagementSecretariat\SecretariatSms;
use App\Enums\FormSubmissionStatus;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\Department;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\SecretariatAiSetting;
use App\Models\SecretariatBaleLink;
use App\Models\SecretariatCommission;
use App\Models\SecretariatMembership;
use App\Models\SecretariatNotificationSetting;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (getenv('GITHUB_ACTIONS')!=='true' || config('database.default')!=='sqlite' || config('database.connections.sqlite.database')!==getenv('RUNNER_TEMP').'/secretariat.sqlite') {
    throw new RuntimeException('Capture fixture is reserved for ephemeral GitHub Actions SQLite only.');
}
$company=Company::factory()->create(['name'=>'سازمان نمونه آموزشی']);
$dep=Department::factory()->create(['name'=>'واحد فنی نمونه','company_id'=>$company->id]);
$dep2=Department::factory()->create(['name'=>'واحد اداری نمونه','company_id'=>$company->id]);
$users=[];
foreach ([
    'chair'=>['رئیس نمونه',SecretariatRole::Chair],
    'manager'=>['مدیر داخلی نمونه',SecretariatRole::InternalManager],
    'worker'=>['کارشناس نمونه',SecretariatRole::Executor],
    'secretary'=>['دبیر کمیسیون نمونه',SecretariatRole::CommissionSecretary],
    'subworker'=>['همکار آزمایشی',SecretariatRole::Executor],
] as $alias=>[$name,$role]) {
    $users[$alias]=User::factory()->create(['name'=>$name,'email'=>$alias.'@example.test','department_id'=>$dep->id]);
    SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$users[$alias]->id,'role'=>$role,'is_active'=>true]);
}
$users['dev']=User::factory()->create(['name'=>'مدیر سامانه نمونه','email'=>'dev@example.test']);
$users['dev']->assignRole(Role::findOrCreate('developer'));
$users['worker']->forceFill(['mobile'=>'09120000000'])->save();
$creator=app(DirectiveCreator::class);$flow=app(DirectiveWorkflow::class);$extras=app(DirectiveExtras::class);
$tasks=[];
$make=function(string $key,string $title,string $state='issued',bool $overdue=false) use($company,$dep,$users,$creator,$flow,&$tasks) {
    $u=$users['worker'];$chair=$users['chair'];
    $d=$creator->create($chair,['company_id'=>$company->id,'department_id'=>$dep->id,'assigned_to'=>$u->id,'supervisor_id'=>$users['manager']->id,
        'title'=>$title,'description'=>'این دستور با داده ساختگی برای آموزش ثبت شده است.','expected_result'=>'ثبت گزارش و تحویل مستند نمونه',
        'priority'=>$overdue?'critical':'important','due_at'=>now()->addDays(3)->toDateTimeString(),'confidential'=>false],$state!=='draft');
    if ($overdue) { $d->forceFill(['due_at'=>now()->subDay()])->save(); }
    if (in_array($state,['received','in_progress','awaiting_review','closed'],true)) { $d=$flow->receive($u,$d); }
    if (in_array($state,['in_progress','awaiting_review','closed'],true)) { $d=$flow->start($u,$d); }
    if (in_array($state,['awaiting_review','closed'],true)) { $d=$flow->submit($u,$d,'گزارش نهایی نمونه'); }
    if ($state==='closed') { $d=$flow->review($chair,$d,true,'تأیید آموزشی'); }
    $tasks[$key]=['id'=>$d->id,'uuid'=>$d->public_id,'title'=>$title];
    return $d;
};
$make('draft','نمونه پیش‌نویس','draft');
$make('issued','نمونه دریافت دستور');
$make('received','نمونه شروع کار','received');
$make('progress','نمونه گزارش پیشرفت','in_progress');
$make('blocked','نمونه اعلام مانع','in_progress');
$make('evidence','نمونه پیوست مستند','in_progress');
$check=$make('checklist','نمونه چک‌لیست','in_progress');
$extras->addWorkItem($users['chair'],$check,['kind'=>'checklist','title'=>'بازبینی مستندات']);
$sub=$make('subtask','نمونه زیرکار','in_progress');
$extras->addWorkItem($users['chair'],$sub,['kind'=>'subtask','title'=>'بازبینی بخش نمونه','assigned_to'=>$users['subworker']->id,'due_at'=>now()->addDay()->toDateTimeString()]);
$make('extension','نمونه تمدید مهلت','in_progress');
$make('submit','نمونه تحویل گزارش','in_progress');
$make('return','نمونه درخواست اصلاح','awaiting_review');
$make('close','نمونه تأیید نهایی','awaiting_review');
$make('closed','نمونه دستور مختومه','closed');
$make('overdue','نمونه دستور معوق','issued',true);

$template=FormTemplate::factory()->create(['title'=>'فرم کمیسیون نمونه','is_active'=>true,'workflow_definition_id'=>null]);
$commission=SecretariatCommission::forceCreate(['company_id'=>$company->id,'form_template_id'=>$template->id,'name'=>'کمیسیون نمونه تله‌کابین','is_active'=>true]);
$commission->secretaries()->attach($users['secretary']);
$directive=$creator->create($users['chair'],['company_id'=>$company->id,'title'=>'دستور نمونه کمیسیون','description'=>'بررسی نمونه','expected_result'=>'مصوبه نمونه','priority'=>'normal']);
$agenda=app(CommissionAgenda::class);$agenda->queue($users['chair'],$directive,$commission);
$submission=FormSubmission::factory()->create(['form_template_id'=>$template->id,'submitted_by'=>$users['secretary']->id,'department_id'=>$dep->id,'submitted_at'=>null,'status'=>FormSubmissionStatus::Draft]);
$agenda->attachPending($users['secretary'],$submission);
SecretariatNotificationSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>false,'database_enabled'=>true,'push_enabled'=>false,'sms_enabled'=>false]);
SecretariatAiSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>false,'daily_limit'=>12]);
app(SecretariatSms::class)->verify($users['dev'],$company->id,$users['worker'],true);
app(SecretariatBaleBinding::class)->configure($users['dev'],$company->id,'123456789:synthetic_test_token',true);
SecretariatBaleLink::forceCreate(['company_id'=>$company->id,'user_id'=>$users['chair']->id,'chat_id'=>'123456','bale_user_id'=>'123456','expires_at'=>now()->addMinutes(30),'reports_enabled'=>false]);
app(SecretariatReportScheduler::class)->save($users['chair'],$company->id,['name'=>'گزارش صبحگاهی نمونه','focus'=>'overdue','period'=>'all','frequency'=>'daily','day_of_week'=>6,'jalali_day'=>1,'time'=>'08:00','is_active'=>false,'bale_enabled'=>false]);
$data=['nonce'=>bin2hex(random_bytes(16)),'company'=>$company->id,'department'=>$dep->id,'users'=>array_map(fn($u)=>$u->id,$users),'commission'=>$commission->id,'submission'=>$submission->id,'template'=>$template->id,'tasks'=>$tasks];
file_put_contents(getenv('RUNNER_TEMP').'/secretariat-fixture.json',json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
