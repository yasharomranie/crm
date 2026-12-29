<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\DirectiveAccess;
use App\Domain\ManagementSecretariat\SecretariatAssistant;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\SecretariatMembership;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

class ManagementSecretariatAssistant extends Page
{
    use HasAccessControlledPage { canAccess as private moduleAccess; }

    protected string $view='filament.pages.management-secretariat-assistant';
    protected static string|BackedEnum|null $navigationIcon=Heroicon::OutlinedSparkles;
    protected static string|\UnitEnum|null $navigationGroup='دبیرخانه هوشمند مدیریت';
    protected static ?string $navigationLabel='دبیر هوشمند';
    protected static ?string $title='دبیر هوشمند پیگیری مدیریت';
    protected static ?int $navigationSort=8;
    public ?int $company=null;
    public string $question='';
    public string $period='all';
    public ?int $department=null;
    public ?int $assignee=null;
    #[Locked] public array $askedFilters=[];
    public function mount(): void
    {
        abort_unless(static::canAccess(),403);
        $companies=$this->companies();
        if ($companies->count()===1) { $this->company=(int)$companies->keys()->first(); }
    }

    private function companies()
    {
        return SecretariatMembership::where('user_id',Auth::id())->where('is_active',true)->with('company')->get()->pluck('company.name','company_id');
    }

    private function historyKey(): string
    {
        return 'secretariat.agent.history.'.Auth::id().'.'.(int)$this->company;
    }

    private function authorizedCompany(): void
    {
        abort_unless(static::canAccess() && $this->company && app(DirectiveAccess::class)->membership(Auth::user(),$this->company),403);
    }

    public function updatedCompany(): void
    {
        $this->department=null; $this->assignee=null; $this->period='all';
        $this->reset('question','asked','askedCompany','askedPeriod','askedFilters','suggestion','reply','aiStatus','scheduleCompany','followupPreview');
    }

    #[Locked] public ?int $scheduleCompany=null;
    #[Locked] public array $followupPreview=[];
    #[Locked] public string $reply='';
    #[Locked] public string $aiStatus='not_requested';

    public function newConversation(): void
    {
        $this->authorizedCompany();
        session()->forget($this->historyKey());
        $this->updatedCompany();
    }

    public function quickQuestion(string $key): void
    {
        $this->authorizedCompany();
        $question=\App\Domain\ManagementSecretariat\SecretariatConversation::QUESTIONS[$key]??null;
        abort_unless($question,422);
        $this->question=$question;
        $this->ask();
    }

    public function revisit(int $index): void
    {
        $this->authorizedCompany();
        $entry=session($this->historyKey(),[])[$index]??null;
        abort_unless(is_array($entry),404);
        // Replay the original question using current permissions, not stored results.
        $this->question=in_array($entry['mode']??null,['report','followup'],true)?($entry['query']?:$entry['asked']):$entry['asked'];
        $this->period=$entry['period']??'all';
        $this->ask();
    }
    public bool $analyzeWithAi=false;
    #[Locked] public string $asked='';
    #[Locked] public ?int $askedCompany=null;
    #[Locked] public string $askedPeriod='all';
    #[Locked] public ?string $suggestion=null;

    public static function accessControlPermission(): string { return 'management-secretariat-assistant.access'; }
    public static function canAccess(): bool
    {
        $user=Auth::user();
        return (bool)($user?->is_active && static::moduleAccess() && SecretariatMembership::where('user_id',$user->id)->where('is_active',true)->exists());
    }
    public function ask(): void
    {
        abort_unless(static::canAccess(),403);
        $data=Validator::make(['company'=>$this->company,'question'=>trim($this->question),'period'=>$this->period],[
            'company'=>'required|integer','question'=>'required|string|max:500','period'=>'required|in:all,today,week,month'])->validate();
        $this->authorizedCompany();
        $service=app(SecretariatAssistant::class);
        $history=session($this->historyKey(),[]);
        $conversation=app(\App\Domain\ManagementSecretariat\SecretariatConversation::class);
        $request=$conversation->interpret($data['question'],$history ? end($history) : null,$data['period']);
        $this->reset('suggestion','reply','asked','askedFilters','askedCompany','aiStatus','scheduleCompany','followupPreview');
        $this->reply=$request['reply'];
        $entry=['asked'=>$data['question'],'mode'=>$request['mode'],'query'=>$request['query'],'period'=>$request['period']];
        if ($request['mode']==='schedule') {
            if (ManagementSecretariatReports::canAccess() && \Illuminate\Support\Facades\Schema::hasTable('secretariat_report_schedules')) {
                $this->scheduleCompany=$this->company;
            } else {
                $this->reply='برای برنامه‌ریزی گزارش شخصی، مجوز گزارش‌های دوره‌ای یا زیرساخت آن در دسترس نیست.';
            }
        }
        if (in_array($request['mode'],['report','followup'],true)) {
            $filters=['period'=>$request['period'],'department'=>$this->department,'assignee'=>$this->assignee];
            $result=$this->analyzeWithAi
                ? $service->analyze(Auth::user(),$data['company'],$request['query'],$filters)
                : $service->evidence(Auth::user(),$data['company'],$request['query'],$filters);
            $this->asked=$request['query']; $this->askedCompany=$data['company'];
            $this->askedPeriod=$request['period']; $this->askedFilters=$filters;
            $this->suggestion=$result['suggestion']??null;
            $this->aiStatus=$this->analyzeWithAi?($result['status']==='ai'?'ai':($result['reason']??'local')):'not_requested';
        }
        // Keep only user prompts and canonical interpretation in the session.
        // Never keep previous result rows, model output, or metrics after access changes.
        $history[]=$entry;
        session()->put($this->historyKey(),array_slice($history,-12));
        $this->question='';
        $this->dispatch('secretariat-agent-reply', state: $this->scheduleCompany ? 'waiting' : (($request['mode']==='schedule' || ($result['scopeAmbiguous']??false) || in_array($this->aiStatus,['provider_failed','provider_unavailable'],true)) ? 'concerned' : 'answered'));
    }

    public function prepareFollowup(string $id): void
    {
        $this->authorizedCompany();
        abort_unless($this->askedCompany===$this->company,403);
        $this->followupPreview=app(\App\Domain\ManagementSecretariat\SecretariatAgentFollowup::class)->preview(Auth::user(),$this->company,$id);
        $this->scheduleCompany=null;
        $this->dispatch('secretariat-agent-reply', state: 'waiting');
    }

    public function confirmFollowup(): void
    {
        $this->authorizedCompany();
        abort_unless($this->askedCompany===$this->company && $this->followupPreview,403);
        $sent=app(\App\Domain\ManagementSecretariat\SecretariatAgentFollowup::class)->send(Auth::user(),$this->company,$this->followupPreview);
        $this->followupPreview=[];
        $this->reply=$sent?'درخواست پیگیری در کارتابل مسئول ثبت شد و رویداد آن در تاریخچه دستور ذخیره شد. پیامک یا بله ارسال نشد.':'امروز برای همین دستور یادآوری داخلی ثبت شده؛ ارسال تکراری انجام نشد.';
        $this->dispatch('secretariat-agent-reply', state: $sent ? 'success' : 'concerned');
    }

    public function cancelFollowup(): void
    {
        $this->authorizedCompany();
        $this->followupPreview=[];
        $this->reply='پیش‌نمایش پیگیری لغو شد؛ هیچ پیامی ارسال نشد.';
        $this->dispatch('secretariat-agent-reply', state: 'idle');
    }

    public function confirmDailyReport(): void
    {
        $this->authorizedCompany();
        abort_unless($this->scheduleCompany===$this->company && ManagementSecretariatReports::canAccess(),403);
        $user=Auth::user();
        $company=$this->company;
        $name='دبیر هوشمند: خلاصه روزانه';
        $created=\Illuminate\Support\Facades\DB::transaction(function () use ($user,$company,$name): bool {
            // Serialize repeat clicks with existing report-scheduler user lock.
            \App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $existing=\App\Models\SecretariatReportSchedule::where('user_id',$user->id)->where('company_id',$company)
                ->where('name',$name)->where('frequency','daily')->where('focus','all')->where('period','all')
                ->where('time','08:00')->where('is_active',true)->where('bale_enabled',false)->where('include_ai',false)
                ->whereNull('department_id')->whereNull('assignee_id')->exists();
            if ($existing) { return false; }
            app(\App\Domain\ManagementSecretariat\SecretariatReportScheduler::class)->save($user,$company,[
                'name'=>$name,'focus'=>'all','period'=>'all','frequency'=>'daily','day_of_week'=>6,'jalali_day'=>1,
                'time'=>'08:00','is_active'=>true,'bale_enabled'=>false,'include_ai'=>false,'department_id'=>null,'assignee_id'=>null,
            ]);
            return true;
        });
        $this->scheduleCompany=null;
        $this->reply=$created?'برنامه روزانه در کارتابل داخلی شما ثبت و فعال شد. اجرای آن به زمان‌بندی سرور وابسته است؛ هیچ پیامک یا پیام بله ارسال نمی‌شود.':'این برنامه فعال از قبل وجود دارد؛ برنامه تکراری ثبت نشد.';
        $this->dispatch('secretariat-agent-reply', state: $created ? 'success' : 'concerned');
    }

    public function cancelDailyReport(): void
    {
        $this->authorizedCompany();
        $this->scheduleCompany=null;
        $this->reply='پیش‌نویس برنامه لغو شد؛ تغییری ثبت نشد.';
        $this->dispatch('secretariat-agent-reply', state: 'idle');
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(),403);
        $companies=$this->companies();
        $valid=$this->company && app(DirectiveAccess::class)->membership(Auth::user(),$this->company);
        $choices=$valid?app(SecretariatAssistant::class)->choices(Auth::user(),$this->company):['department'=>[],'assignee'=>[]];
        $result=null; $scopeChanged=false;
        if ($valid && $this->askedCompany===$this->company && $this->asked!=='') {
            foreach (['department','assignee'] as $field) {
                if (!empty($this->askedFilters[$field]) && !array_key_exists($this->askedFilters[$field],$choices[$field])) { $scopeChanged=true; }
            }
            if (!$scopeChanged) {
                $result=app(SecretariatAssistant::class)->evidence(Auth::user(),$this->company,$this->asked,$this->askedFilters);
            }
        }
        $history=$valid?session($this->historyKey(),[]):[];
        $operations=$valid?app(\App\Domain\ManagementSecretariat\SecretariatConversation::class)->operations(Auth::user(),$this->company):null;
        $last=$history?end($history):null;
        $followupDesk=$valid && ($last['mode']??null)==='operations'
            ? app(\App\Domain\ManagementSecretariat\SecretariatFollowupDesk::class)->snapshot(Auth::user(),$this->company):null;
        $canFollowup=$valid && app(DirectiveAccess::class)->canIssue(Auth::user(),$this->company);
        $previewVisible=$canFollowup && $result && $this->followupPreview &&
            $result['rows']->contains(fn($row)=>$row->public_id===$this->followupPreview['id']);
        return compact('companies','choices','result','history','operations','scopeChanged','canFollowup','previewVisible','followupDesk');
    }
}

