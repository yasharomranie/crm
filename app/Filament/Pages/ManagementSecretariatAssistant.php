<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\DirectiveAccess;
use App\Domain\ManagementSecretariat\SecretariatAssistant;
use App\Domain\ManagementSecretariat\SecretariatDirectiveAgent;
use App\Domain\ManagementSecretariat\SecretariatDirectiveLookup;
use App\Domain\ManagementSecretariat\SecretariatWorkAgent;
use App\Filament\Pages\Concerns\InteractsWithSecretariatWorkAgent;
use App\Models\ManagementDirective;
use Illuminate\Validation\ValidationException;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\SecretariatMembership;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

class ManagementSecretariatAssistant extends Page
{
    use HasAccessControlledPage { canAccess as private moduleAccess; }
    use InteractsWithSecretariatWorkAgent;
    use WithFileUploads;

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
        $this->restoreDirectiveDraft();
        $this->restoreWork();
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
        $this->workEvidence=null;
        $this->reset('question','asked','askedCompany','askedPeriod','askedFilters','suggestion','reply','aiStatus','scheduleCompany','followupPreview','directiveRevision','directiveReceipt','targetQuery','targetId','targetFollowup','workRevision','workReceipt');
        $this->restoreDirectiveDraft();
        $this->restoreWork();
    }

    #[Locked] public ?int $scheduleCompany=null;
    #[Locked] public array $followupPreview=[];
    #[Locked] public string $reply='';
    #[Locked] public string $aiStatus='not_requested';

    public function newConversation(): void
    {
        $this->authorizedCompany();
        app(\App\Domain\ManagementSecretariat\SecretariatDirectiveContext::class)->forget(Auth::user(),$this->company);
        session()->forget([$this->historyKey(),$this->draftKey(),$this->workKey()]);
        $this->updatedCompany();
    }

    public function quickQuestion(string $key): void
    {
        $this->authorizedCompany();
        if ($this->directiveDraft() || $this->workDraft()) { $this->reply='ابتدا پیش‌نویس عملیات را تکمیل یا لغو کنید، سپس می‌توانید گزارش تازه بخواهید.'; return; }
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
        if ($this->directiveDraft() || $this->workDraft() || in_array($entry['mode']??null,['directive','target_followup','work'],true)) {
            $this->reply='پرسش اجرایی گذشته خودکار تکرار نمی‌شود. ابتدا پیش‌نویس را تکمیل یا لغو کنید؛ برای ثبت دستور تازه، گفت‌وگویی تازه آغاز کنید.'; return;
        }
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
            'company'=>'required|integer','question'=>'required|string|max:6000','period'=>'required|in:all,today,week,month'])->validate();
        $this->authorizedCompany();
        $agent=app(SecretariatDirectiveAgent::class);
        $draft=$this->directiveDraft();
        $workRequest=app(SecretariatWorkAgent::class)->request($data['question']);
        if ($draft) {
            if($workRequest) {
                $this->reply='ابتدا پیش‌نویس ثبت دستور را تکمیل یا لغو کنید؛ عملیات کارتابل هنوز آغاز نشده است.';
                $this->question='';return;
            }
            $this->converseDirective($data['question']);
            return;
        }
        if($this->workDraft()||$workRequest) {
            if($agent->recognizes($data['question'])) {$this->reply='ابتدا پیش‌نویس عملیات کارتابل را تکمیل یا لغو کنید.';$this->question='';return;}
            $this->converseWork($data['question'],$workRequest);
            return;
        }
        $this->workReceipt=null;
        $context=app(\App\Domain\ManagementSecretariat\SecretariatDirectiveContext::class);
        $contextIntent=$context->intent($data['question']);
        if($contextIntent) {
            $reference=$context->current(Auth::user(),$this->company);
            if($reference) {
                $this->askTarget($data['question'],['mode'=>$contextIntent,'reference'=>$reference]);
            } else {
                $this->resetDirectiveContext();
                $this->reply='مرجع مشخص و قابل مشاهده‌ای برای «همان دستور» ندارم؛ لطفاً عنوان دقیق یا شناسه دستور را بفرمایید. هیچ عملیاتی انجام نشد.';
                $history=session($this->historyKey(),[]);
                $history[]=['asked'=>$data['question'],'mode'=>'clarify','query'=>'','period'=>'all'];
                session()->put($this->historyKey(),array_slice($history,-12));
                $this->question='';
                $this->dispatch('secretariat-agent-reply',state:'concerned');
            }
            return;
        }
        $lookup=app(SecretariatDirectiveLookup::class)->request($data['question']);
        if ($lookup) {
            $this->askTarget($data['question'],$lookup);
            return;
        }
        if ($agent->recognizes($data['question'])) {
            $this->converseDirective($data['question']);
            return;
        }
        $canonical=$agent->canonicalAssignment($data['question']);
        if($canonical) {
            $this->converseDirective($data['question'],$canonical);
            return;
        }
        Validator::make(['question'=>$data['question']],['question'=>'required|string|max:500'])->validate();
        $this->reset('targetQuery','targetId','targetFollowup');
        $service=app(SecretariatAssistant::class);
        $history=session($this->historyKey(),[]);
        $conversation=app(\App\Domain\ManagementSecretariat\SecretariatConversation::class);
        $request=$conversation->interpret($data['question'],$history ? end($history) : null,$data['period']);
        if(in_array($request['mode'],['report','followup','operations'],true)) $context->forget(Auth::user(),$this->company);
        $this->reset('suggestion','reply','asked','askedFilters','askedCompany','aiStatus','scheduleCompany','followupPreview','directiveReceipt');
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

    #[Locked] public string $directiveRevision='';
    #[Locked] public ?string $directiveReceipt=null;
    #[Locked] public string $targetQuery='';
    #[Locked] public ?string $targetId=null;
    #[Locked] public bool $targetFollowup=false;

    private function askTarget(string $question,array $request): void
    {
        $this->authorizedCompany();
        abort_unless(!$this->directiveDraft()&&!$this->workDraft(),403);
        $this->resetDirectiveContext();
        $this->targetQuery=$request['reference'];
        $this->targetFollowup=$request['mode']==='followup';
        $this->askedCompany=$this->company;
        $rows=app(SecretariatDirectiveLookup::class)->find(Auth::user(),$this->company,$this->targetQuery);
        $context=app(\App\Domain\ManagementSecretariat\SecretariatDirectiveContext::class);
        $context->forget(Auth::user(),$this->company);
        $this->reply=$rows->isEmpty()?'دستور منطبق و قابل مشاهده در این سازمان پیدا نشد. عنوان دقیق یا شناسه دستور را بررسی کنید.'
            :($rows->count()>1?'چند دستور با این عنوان در دسترس است؛ دستور مورد نظر را انتخاب کنید.':'وضعیت فعلی این دستور را از CRM بررسی کردم.');
        if ($rows->count()===1) {
            $this->targetId=$rows->first()->public_id;
            $this->rememberDirectiveContext($this->targetId);
            if ($this->targetFollowup) $this->targetPreview($this->targetId);
        }
        $history=session($this->historyKey(),[]);
        $history[]=['asked'=>$question,'mode'=>$this->targetFollowup?'target_followup':'target_status','query'=>'','period'=>'all'];
        session()->put($this->historyKey(),array_slice($history,-12));
        $this->question='';
        $this->dispatch('secretariat-agent-reply',state:$this->followupPreview?'waiting':($rows->isEmpty()?'concerned':'answered'));
    }

    public function chooseTargetDirective(string $id): void
    {
        $this->authorizedCompany();
        abort_unless(!$this->directiveDraft() && !$this->workDraft() && $this->targetQuery!=='' && $this->askedCompany===$this->company,403);
        $rows=app(SecretariatDirectiveLookup::class)->find(Auth::user(),$this->company,$this->targetQuery);
        abort_unless($rows->contains(fn($row)=>$row->public_id===$id),404);
        $this->targetId=$id;
        $this->rememberDirectiveContext($id);
        $this->followupPreview=[];
        $this->reply='وضعیت فعلی دستور انتخاب‌شده را بررسی کردم.';
        if ($this->targetFollowup) $this->targetPreview($id);
        $this->dispatch('secretariat-agent-reply',state:$this->followupPreview?'waiting':'answered');
    }

    private function targetPreview(string $id): void
    {
        if (!app(DirectiveAccess::class)->canIssue(Auth::user(),$this->company)) {
            $this->reply='وضعیت دستور قابل مشاهده است؛ برای درخواست پیگیری داخلی، نقش صادرکننده لازم است. هیچ پیامی ارسال نشد.';
            return;
        }
        try {
            $this->followupPreview=app(\App\Domain\ManagementSecretariat\SecretariatAgentFollowup::class)->preview(Auth::user(),$this->company,$id);
            $this->reply='پیش‌نمایش پیگیری داخلی آماده شد؛ تا تأیید شما پیامی ثبت نمی‌شود.';
        } catch (ValidationException $error) {
            $this->followupPreview=[];
            $this->reply=$error->validator->errors()->first().' هیچ پیامی ارسال نشد.';
        }
    }

    public function prepareTargetFollowup(): void
    {
        $this->authorizedCompany();
        abort_unless(!$this->directiveDraft() && !$this->workDraft() && $this->targetId && $this->targetQuery && $this->askedCompany===$this->company,403);
        $rows=app(SecretariatDirectiveLookup::class)->find(Auth::user(),$this->company,$this->targetQuery);
        abort_unless($rows->contains(fn($row)=>$row->public_id===$this->targetId),404);
        $this->targetPreview($this->targetId);
        $this->dispatch('secretariat-agent-reply',state:$this->followupPreview?'waiting':'concerned');
    }


    private function draftKey(): string
    {
        return 'secretariat.agent.directive.'.Auth::id().'.'.(int)$this->company;
    }

    private function directiveDraft(): ?array
    {
        $draft=session($this->draftKey());
        if (!app(SecretariatDirectiveAgent::class)->valid(Auth::user(),(int)$this->company,$draft)) {
            session()->forget($this->draftKey());
            return null;
        }
        return $draft;
    }

    private function restoreDirectiveDraft(): void
    {
        if (!$this->company) return;
        $draft=$this->directiveDraft();
        if ($draft) {
            $this->directiveRevision=$draft['revision'];
            $this->reply=app(SecretariatDirectiveAgent::class)->prompt($draft);
            return;
        }
        // Only the operation public ID, never its results or participants, is
        // remembered. Re-query the visible record after a refresh before
        // presenting any success receipt.
        $history=session($this->historyKey(),[]);
        $latest=$history?end($history):null;
        $id=$latest['receipt']??null;
        if (is_string($id) && app(SecretariatDirectiveAgent::class)->allowed(Auth::user(),$this->company)
            && app(DirectiveAccess::class)->visible(Auth::user())->where('company_id',$this->company)->where('issued_by',Auth::id())->where('public_id',$id)->exists()) {
            $this->directiveReceipt=$id;
            $this->reply='دستور ثبت شده است. وضعیت فعلی آن را در کارت زیر می‌بینید.';
        } elseif (($latest['mode']??null)==='directive' && !$id) {
            // Expired or revoked drafts must never look like current previews.
            $this->reply=($latest['terminal']??false) && is_string($latest['reply']??null) ? $latest['reply'] : 'پیش‌نویس این گفت‌وگو دیگر فعال نیست. برای ثبت تازه، دستور جدیدی آغاز کنید.';
        }
    }

    private function rememberDirectiveMessage(string $message): void
    {
        $history=session($this->historyKey(),[]);
        $history[]=['asked'=>$message,'mode'=>'directive','query'=>'','period'=>'all'];
        session()->put($this->historyKey(),array_slice($history,-12));
    }

    private function rememberDirectiveReply(?string $receipt=null,bool $terminal=false): void
    {
        $history=session($this->historyKey(),[]);
        $last=array_key_last($history);
        if ($last===null || ($history[$last]['mode']??null)!=='directive') return;
        // These are deterministic guidance strings, not queried data or model
        // output. A successful receipt is rendered only after a fresh query.
        if ($receipt) $history[$last]['receipt']=$receipt;
        else { $history[$last]['reply']=$this->reply; $history[$last]['terminal']=$terminal; }
        session()->put($this->historyKey(),$history);
    }

    private function rememberDirectiveContext(string $id): void
    {
        // A failure in the optional reference memory must not hide a successful domain operation.
        try {
            app(\App\Domain\ManagementSecretariat\SecretariatDirectiveContext::class)->remember(Auth::user(),$this->company,$id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function resetDirectiveContext(): void
    {
        $this->reset('suggestion','asked','askedFilters','askedCompany','aiStatus','scheduleCompany','followupPreview','directiveReceipt','targetQuery','targetId','targetFollowup');
    }

    private function storeDirectiveDraft(array $draft): void
    {
        if ($draft['cancelled']??false) {
            session()->forget($this->draftKey());
            $this->directiveRevision='';
            $this->reply='پیش‌نویس دستور لغو شد؛ هیچ دستور یا پیامی ثبت نشد.';
            $this->rememberDirectiveReply(terminal:true);
            $this->dispatch('secretariat-agent-reply',state:'idle');
            return;
        }
        $agent=app(SecretariatDirectiveAgent::class);
        session()->put($this->draftKey(),$draft);
        $this->directiveRevision=$draft['revision'];
        $this->reply=$agent->prompt($draft);
        $this->rememberDirectiveReply();
        $this->dispatch('secretariat-agent-reply',state:$agent->stage($draft)==='ready'?'waiting':($draft['notice']?'concerned':'answered'));
    }

    private function assertCurrentDraft(): array
    {
        $this->authorizedCompany();
        abort_unless(!$this->workDraft()&&app(SecretariatDirectiveAgent::class)->allowed(Auth::user(),$this->company),403);
        $draft=$this->directiveDraft();
        if (!$draft || !hash_equals($draft['revision'],$this->directiveRevision)) {
            throw ValidationException::withMessages(['question'=>'پیش‌نویس منقضی یا در تب دیگری تغییر کرده است. صفحه را تازه‌سازی کنید؛ هیچ عملیات تازه‌ای انجام نشد.']);
        }
        return $draft;
    }

    public function startDirective(): void
    {
        $this->authorizedCompany();
        if($this->workDraft()) { $this->reply='ابتدا پیش‌نویس عملیات کارتابل را تکمیل یا لغو کنید.';return; }
        $this->workReceipt=null;
        $this->converseDirective('یک دستور ثبت کن');
    }

    private function converseDirective(string $message,?string $canonical=null): void
    {
        $this->authorizedCompany();
        $agent=app(SecretariatDirectiveAgent::class);
        $this->resetDirectiveContext();
        $this->rememberDirectiveMessage($message);
        if (!$agent->allowed(Auth::user(),$this->company)) {
            $this->reply='ثبت دستور برای این سازمان به مجوز صفحه ثبت و نقش صادرکننده نیاز دارد. هیچ دستوری ثبت نشد.';
            $this->rememberDirectiveReply(terminal:true);
            $this->question='';
            $this->dispatch('secretariat-agent-reply',state:'concerned');
            return;
        }
        $draft=$this->directiveDraft();
        if ($draft) {
            $this->assertCurrentDraft();
            if ($agent->recognizes($message)) {
                $this->reply='پیش‌نویس ناتمامی دارید. ابتدا آن را تکمیل یا لغو کنید.';
                $this->rememberDirectiveReply();
                $this->question='';
                return;
            }
            $draft=$agent->advance(Auth::user(),$this->company,$draft,$message);
        } else {
            $draft=$agent->begin(Auth::user(),$this->company,$canonical??$message);
            if($canonical) $draft['notice']='برداشت من واگذاری یک دستور است، نه ارسال پیام. پیش‌نویس را بررسی کنید؛ '.($draft['notice']??'');
        }
        $this->question='';
        $this->storeDirectiveDraft($draft);
    }

    public function selectDirectiveOption(string $field,string $value): void
    {
        $draft=$this->assertCurrentDraft();
        $agent=app(SecretariatDirectiveAgent::class);
        $next=$agent->choose(Auth::user(),$this->company,$draft,$field,$value);
        // Do not cache queried participant or commission names in history.
        $label=in_array($field,['route','priority','confidential'],true)
            ? ($agent->choices(Auth::user(),$this->company,$field)[$value]??'گزینه انتخاب‌شده')
            : 'انتخاب '.SecretariatDirectiveAgent::LABELS[$field].' از گزینه‌های مجاز';
        $this->rememberDirectiveMessage($label);
        $this->storeDirectiveDraft($next);
    }

    public function editDirectiveField(string $field): void
    {
        $draft=$this->assertCurrentDraft();
        $agent=app(SecretariatDirectiveAgent::class);
        $next=$agent->edit(Auth::user(),$this->company,$draft,$field);
        $this->rememberDirectiveMessage('اصلاح '.SecretariatDirectiveAgent::LABELS[$field]);
        $this->storeDirectiveDraft($next);
    }

    public function deferDirectiveDue(): void
    {
        $draft=$this->assertCurrentDraft();
        abort_unless(($draft['values']['route']??null)==='commission' && app(SecretariatDirectiveAgent::class)->stage($draft)==='due_at',422);
        $this->converseDirective('موعد را کمیسیون تعیین کند');
    }

    public function cancelDirective(): void
    {
        $draft=$this->assertCurrentDraft();
        $this->rememberDirectiveMessage('لغو پیش‌نویس دستور');
        $this->storeDirectiveDraft(app(SecretariatDirectiveAgent::class)->advance(Auth::user(),$this->company,$draft,'لغو'));
    }

    public function confirmDirective(): void
    {
        $draft=$this->assertCurrentDraft();
        abort_unless(app(SecretariatDirectiveAgent::class)->stage($draft)==='ready',422);
        try {
            $directive=app(SecretariatDirectiveAgent::class)->execute(Auth::user(),$this->company,$draft);
        } catch (ValidationException $error) {
            $this->reply='دستور ثبت نشد: '.$error->validator->errors()->first().' اطلاعات را اصلاح و دوباره بررسی کنید.';
            $this->dispatch('secretariat-agent-reply',state:'concerned');
            return;
        }
        session()->forget($this->draftKey());
        $this->directiveRevision='';
        $this->directiveReceipt=$directive->public_id;
        $this->rememberDirectiveContext($directive->public_id);
        $this->rememberDirectiveMessage('تأیید نهایی ثبت دستور');
        $this->reply=$draft['values']['route']==='commission'?'دستور ثبت شد و در صف کمیسیون قرار گرفت.':'دستور واقعاً صادر شد و در کارتابل مسئول قرار گرفت.';
        $this->rememberDirectiveReply($directive->public_id);
        $this->dispatch('secretariat-agent-reply',state:'success');
    }

    public function prepareFollowup(string $id): void
    {
        $this->authorizedCompany();
        abort_unless(!$this->directiveDraft() && !$this->workDraft() && $this->askedCompany===$this->company,403);
        $this->followupPreview=app(\App\Domain\ManagementSecretariat\SecretariatAgentFollowup::class)->preview(Auth::user(),$this->company,$id);
        $this->scheduleCompany=null;
        $this->dispatch('secretariat-agent-reply', state: 'waiting');
    }

    public function confirmFollowup(): void
    {
        $this->authorizedCompany();
        abort_unless(!$this->directiveDraft() && !$this->workDraft() && $this->askedCompany===$this->company && $this->followupPreview,403);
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
        abort_unless(!$this->directiveDraft() && !$this->workDraft() && $this->scheduleCompany===$this->company && ManagementSecretariatReports::canAccess(),403);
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
        $entryBriefing=$valid&&!$last?app(\App\Domain\ManagementSecretariat\SecretariatWorkAgent::class)->briefing(Auth::user(),$this->company):[];
        $followupDesk=$valid && ($last['mode']??null)==='operations'
            ? app(\App\Domain\ManagementSecretariat\SecretariatFollowupDesk::class)->snapshot(Auth::user(),$this->company):null;
        $canFollowup=$valid && app(DirectiveAccess::class)->canIssue(Auth::user(),$this->company);
        $previewVisible=$canFollowup && $result && $this->followupPreview &&
            $result['rows']->contains(fn($row)=>$row->public_id===$this->followupPreview['id']);
        $agent=app(SecretariatDirectiveAgent::class);
        $targetRows=collect();
        if ($valid && $this->targetQuery!=='' && $this->askedCompany===$this->company) {
            $targetRows=app(SecretariatDirectiveLookup::class)->find(Auth::user(),$this->company,$this->targetQuery);
            if ($this->targetId) $targetRows=$targetRows->filter(fn($row)=>$row->public_id===$this->targetId)->values();
        }
        $targetPreviewVisible=$canFollowup && $this->targetId && $this->followupPreview
            && $targetRows->contains(fn($row)=>$row->public_id===$this->followupPreview['id']);
        $canCreateDirective=$valid && $agent->allowed(Auth::user(),$this->company);
        $draft=$canCreateDirective?$this->directiveDraft():null;
        $draftStale=$draft && !hash_equals($draft['revision'],$this->directiveRevision);
        $draftStage=$draft && !$draftStale?$agent->stage($draft):null;
        $draftRows=$draftStage?$agent->preview(Auth::user(),$this->company,$draft):[];
        $draftOptions=$draftStage?array_slice($agent->choices(Auth::user(),$this->company,$draftStage),0,30,true):[];
        $receipt=$canCreateDirective && $this->directiveReceipt
            ? app(DirectiveAccess::class)->visible(Auth::user())->where('company_id',$this->company)->where('issued_by',Auth::id())->where('public_id',$this->directiveReceipt)->first():null;
        return compact('companies','choices','result','history','operations','scopeChanged','canFollowup','previewVisible','followupDesk','entryBriefing','canCreateDirective','draft','draftStale','draftStage','draftRows','draftOptions','receipt','targetRows','targetPreviewVisible')+$this->workViewData((bool)$valid);
    }
}

