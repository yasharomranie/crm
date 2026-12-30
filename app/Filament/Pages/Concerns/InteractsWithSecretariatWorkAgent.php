<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\ManagementSecretariat\SecretariatWorkAgent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait InteractsWithSecretariatWorkAgent
{
    #[Locked] public string $workRevision='';
    #[Locked] public ?array $workReceipt=null;
    public $workEvidence=null;

    private function workKey(): string
    {
        return 'secretariat.agent.work.'.Auth::id().'.'.(int)$this->company;
    }

    private function workDraft(): ?array
    {
        if(!$this->company)return null;
        $draft=session($this->workKey());
        if(!app(SecretariatWorkAgent::class)->valid(Auth::user(),$this->company,$draft)) {
            session()->forget($this->workKey());return null;
        }
        return $draft;
    }

    private function restoreWork(): void
    {
        if(!$this->company)return;
        $draft=$this->workDraft();
        if($draft) {
            $this->workRevision=$draft['revision'];
            $this->reply=app(SecretariatWorkAgent::class)->prompt($draft);
            return;
        }
        $history=session($this->historyKey(),[]);$last=$history?end($history):null;
        if(($last['mode']??null)!=='work')return;
        if(is_array($last['receipt']??null)) {
            $id=$last['receipt']['id']??'';
            if(app(SecretariatWorkAgent::class)->receiptRecord(Auth::user(),$this->company,$id,$last['receipt']['kind']??'')) {
                $this->workReceipt=$last['receipt'];
                $this->reply='عملیات در تاریخچه دستور ثبت شده است. وضعیت فعلی را در کارت زیر ببینید.';
            }
        } elseif(is_string($last['reply']??null)&&($last['terminal']??false)) $this->reply=$last['reply'];
        else $this->reply='پیش‌نویس عملیات دیگر فعال نیست. عملیات تازه‌ای آغاز کنید.';
    }

    private function rememberWorkMessage(string $message): void
    {
        $history=session($this->historyKey(),[]);
        $history[]=['asked'=>$message,'mode'=>'work','query'=>'','period'=>'all'];
        session()->put($this->historyKey(),array_slice($history,-12));
    }

    private function rememberWorkReply(?array $receipt=null,bool $terminal=false): void
    {
        $history=session($this->historyKey(),[]);$last=array_key_last($history);
        if($last===null||($history[$last]['mode']??null)!=='work')return;
        if($receipt)$history[$last]['receipt']=$receipt;
        else {$history[$last]['reply']=$this->reply;$history[$last]['terminal']=$terminal;}
        session()->put($this->historyKey(),$history);
    }

    private function assertWorkDraft(): array
    {
        $this->authorizedCompany();
        abort_unless(!$this->directiveDraft()&&app(SecretariatWorkAgent::class)->allowed(Auth::user(),$this->company),403);
        $draft=$this->workDraft();
        if(!$draft||!hash_equals($draft['revision'],$this->workRevision))throw ValidationException::withMessages(['question'=>'پیش‌نویس منقضی یا در تب دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.']);
        return $draft;
    }

    private function storeWork(array $draft): void
    {
        if($draft['cancelled']??false) {
            session()->forget($this->workKey());$this->workRevision='';$this->workEvidence=null;
            $this->reply='پیش‌نویس عملیات لغو شد؛ هیچ گزارش یا تمدیدی ثبت نشد.';
            $this->rememberWorkReply(terminal:true);
            $this->dispatch('secretariat-agent-reply',state:'idle');return;
        }
        $agent=app(SecretariatWorkAgent::class);
        session()->put($this->workKey(),$draft);$this->workRevision=$draft['revision'];
        $this->reply=$agent->prompt($draft);
        $this->rememberWorkReply();
        $this->dispatch('secretariat-agent-reply',state:$agent->stage($draft)==='ready'?'waiting':($draft['notice']?'concerned':'answered'));
    }

    private function converseWork(string $message,?array $request): void
    {
        $this->authorizedCompany();
        abort_unless(!$this->directiveDraft(),403);
        $agent=app(SecretariatWorkAgent::class);
        $this->resetDirectiveContext();$this->workReceipt=null;
        $this->rememberWorkMessage($message);
        $draft=$this->workDraft();
        if(!$agent->allowed(Auth::user(),$this->company)) {
            $this->reply='عملیات کارتابل نیازمند دسترسی داشبورد و عضویت فعال این سازمان است.';
            $this->rememberWorkReply(terminal:true);
        } elseif($draft) {
            $this->assertWorkDraft();
            if($request) {
                $this->reply='ابتدا پیش‌نویس عملیات فعلی را تکمیل یا لغو کنید.';
                $this->rememberWorkReply();
            } else $this->storeWork($agent->advance(Auth::user(),$this->company,$draft,$message));
        } elseif($request) $this->storeWork($agent->begin(Auth::user(),$this->company,$request));
        $this->question='';
    }

    public function startWorkAction(string $kind): void
    {
        $this->authorizedCompany();
        abort_unless(isset(SecretariatWorkAgent::KINDS[$kind]),422);
        if($this->directiveDraft()||$this->workDraft()) {
            $this->reply='ابتدا پیش‌نویس عملیات فعلی را تکمیل یا لغو کنید.';return;
        }
        $this->converseWork(SecretariatWorkAgent::KINDS[$kind].' دستور',['kind'=>$kind,'reference'=>'','parts'=>[]]);
    }

    /** Start a proposal from a role-scoped evidence card; never acts immediately. */
    public function startWorkActionFor(string $kind,string $id): void
    {
        $this->authorizedCompany();
        abort_unless(isset(SecretariatWorkAgent::KINDS[$kind])&&\Illuminate\Support\Str::isUuid($id),422);
        if($this->directiveDraft()||$this->workDraft()) {
            $this->reply='ابتدا پیش‌نویس عملیات فعلی را تکمیل یا لغو کنید.';return;
        }
        $this->converseWork(SecretariatWorkAgent::KINDS[$kind].' دستور',['kind'=>$kind,'reference'=>$id,'parts'=>[]]);
    }

    public function chooseWorkDirective(string $id): void
    {
        $draft=$this->assertWorkDraft();$agent=app(SecretariatWorkAgent::class);
        $next=$agent->choose(Auth::user(),$this->company,$draft,$id);
        $this->rememberWorkMessage('انتخاب دستور مجاز از کارتابل');
        $this->storeWork($next);
    }

    public function chooseWorkAssignee(int $id): void
    {
        $draft=$this->assertWorkDraft();
        $next=app(SecretariatWorkAgent::class)->chooseAssignee(Auth::user(),$this->company,$draft,$id);
        $this->rememberWorkMessage('انتخاب مسئول جدید از سازمان');
        $this->storeWork($next);
    }

    public function editWorkField(string $field): void
    {
        $draft=$this->assertWorkDraft();$agent=app(SecretariatWorkAgent::class);
        $next=$agent->edit(Auth::user(),$this->company,$draft,$field);
        $this->rememberWorkMessage('اصلاح اطلاعات پیش‌نویس');
        $this->storeWork($next);
    }

    public function cancelWork(): void
    {
        $draft=$this->assertWorkDraft();
        $this->rememberWorkMessage('لغو پیش‌نویس عملیات کارتابل');
        $this->storeWork(app(SecretariatWorkAgent::class)->advance(Auth::user(),$this->company,$draft,'لغو'));
    }

    public function attachWorkEvidence(): void
    {
        $draft=$this->assertWorkDraft();
        abort_unless($draft['kind']==='submit',403);
        $this->validate(['workEvidence'=>'required|file|max:10240|mimes:pdf,jpg,jpeg,png,webp,docx,xlsx,txt']);
        $result=app(SecretariatWorkAgent::class)->attachEvidence(Auth::user(),$this->company,$draft,$this->workEvidence);
        $this->workEvidence=null;
        $this->rememberWorkMessage('ثبت مدرک خصوصی برای دستور');
        if($result['draft']) {
            $this->storeWork($result['draft']);
        } else {
            session()->forget($this->workKey());$this->workRevision='';
            $this->reply='مدرک ثبت شد، اما وضعیت دستور تغییر کرده است. نتیجه هنوز ارسال نشده؛ عملیات تازه‌ای آغاز کنید.';
            $this->rememberWorkReply(terminal:true);
            $this->dispatch('secretariat-agent-reply',state:'concerned');
        }
    }

    public function confirmWork(): void
    {
        $draft=$this->assertWorkDraft();
        abort_unless(app(SecretariatWorkAgent::class)->stage($draft)==='ready',422);
        try {$result=app(SecretariatWorkAgent::class)->execute(Auth::user(),$this->company,$draft);}
        catch(ValidationException $error) {
            $this->reply='عملیات ثبت نشد: '.$error->validator->errors()->first();
            $this->dispatch('secretariat-agent-reply',state:'concerned');return;
        }
        session()->forget($this->workKey());$this->workRevision='';$this->workEvidence=null;
        $this->workReceipt=['id'=>$result['record']->public_id,'kind'=>$draft['kind']];
        $this->rememberDirectiveContext($result['record']->public_id);
        $this->rememberWorkMessage('تأیید نهایی عملیات کارتابل');
        $this->reply=!$result['created']?'این عملیات قبلاً ثبت شده است؛ ثبت تکراری انجام نشد.':match($draft['kind']) {
            'receive'=>'دریافت دستور در تاریخچه ثبت شد؛ اکنون می‌توانید کار را شروع کنید.',
            'start'=>'شروع اجرای دستور ثبت شد؛ وضعیت اکنون در حال انجام است.',
            'submit'=>'نتیجه نهایی برای بررسی ثبت شد؛ دستور هنوز بسته نشده است.',
            'approve'=>'نتیجه تأیید و دستور به‌صورت نهایی بسته شد.',
            'return'=>'گزارش برای اصلاح برگشت داده شد؛ دستور بسته نشده است.',
            'extension_approve'=>'درخواست تمدید پذیرفته شد و مهلت جدید ثبت شد.',
            'extension_reject'=>'درخواست تمدید رد شد؛ مهلت فعلی تغییر نکرد.',
            'reassign'=>'مسئول جدید ثبت شد و دستور منتظر دریافت اوست.',
            'extension'=>'درخواست تمدید در تاریخچه دستور ثبت شد؛ مهلت فعلی بدون تصمیم صادرکننده تغییر نکرد.',
            'blocker'=>'گزارش مانع و درصد پیشرفت ثبت شد و دستور در وضعیت دارای مانع قرار گرفت.',
            default=>'گزارش پیشرفت و درصد انجام در تاریخچه دستور ثبت شد.',
        };
        $this->rememberWorkReply($this->workReceipt);
        $this->dispatch('secretariat-agent-reply',state:'success');
    }

    private function workViewData(bool $valid): array
    {
        $agent=app(SecretariatWorkAgent::class);
        $canWork=$valid&&$agent->allowed(Auth::user(),$this->company);
        $workActionOptions=$canWork?$agent->availableKinds(Auth::user(),$this->company):[];
        $workDraft=$canWork?$this->workDraft():null;
        $workStale=$workDraft&&!hash_equals($workDraft['revision'],$this->workRevision);
        $workStage=$workDraft&&!$workStale?$agent->stage($workDraft):null;
        $workRows=$workStage?$agent->preview($workDraft):[];
        $workCandidates=$workStage==='target'?$agent->candidates(Auth::user(),$this->company,$workDraft):collect();
        $workRecord=$workStage&&$workStage!=='target'?$agent->current(Auth::user(),$this->company,$workDraft):null;
        $workRecordStale=$workStage&&$workStage!=='target'&&$agent->stale($workRecord,$workDraft);
        $workAssignees=$workStage&&$workDraft['kind']==='reassign'?$agent->assigneeOptions(Auth::user(),$this->company,$workDraft):[];
        $workEvidenceCount=$workStage&&$workDraft['kind']==='submit'&&$workRecord&&!$workRecordStale?$workRecord->attachments()->count():0;
        $workReceiptRecord=$canWork&&$this->workReceipt
            ? $agent->receiptRecord(Auth::user(),$this->company,$this->workReceipt['id'],$this->workReceipt['kind']??''):null;
        return compact('canWork','workActionOptions','workDraft','workStale','workStage','workRows','workCandidates','workRecord','workRecordStale','workAssignees','workEvidenceCount','workReceiptRecord');
    }
}
