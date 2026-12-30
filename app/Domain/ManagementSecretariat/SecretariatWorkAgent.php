<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Models\ManagementDirective;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\Jalalian;

/** Employee's conversational progress, blocker and extension proposals. */
final class SecretariatWorkAgent
{
    public const KINDS=['receive'=>'دریافت','start'=>'شروع','progress'=>'گزارش پیشرفت','blocker'=>'گزارش مانع','extension'=>'درخواست تمدید','submit'=>'ارسال نتیجه','approve'=>'تأیید نهایی','return'=>'برگشت برای اصلاح'];

    private const PROGRESS_KINDS=['progress','blocker'];
    private const SIMPLE_KINDS=['receive','start'];
    private const REVIEW_KINDS=['approve','return'];

    public function __construct(private readonly DirectiveAccess $access,private readonly SecretariatDirectiveLookup $lookup) {}

    private function normalize(string $s): string
    {
        return SecretariatQuestion::normalize(strtr($s,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']));
    }

    public function request(string $message): ?array
    {
        $parts=preg_split('/[؛;\r\n]+/u',trim($message))?:[];
        $first=$this->normalize(array_shift($parts)??'');
        $labels=[];
        foreach(self::KINDS as $kind=>$label) $labels[$this->normalize($label)]=$kind;
        $labels['تایید نهایی']='approve';
        $alternatives=implode('|',array_map(fn(string $label)=>preg_quote($label,'/'),array_keys($labels)));
        if(preg_match('/^(?:ثبت\s+)?('.$alternatives.')\s+دستور$/u',$first,$generic)) {
            return ['kind'=>$labels[$generic[1]],'reference'=>'','parts'=>$parts];
        }
        if(!preg_match('/^(?:لطفا\s+|لطفاً\s+)?(?:ثبت\s+)?('.$alternatives.')\s+دستور\s*[:：]\s*(.+)$/u',$first,$m)) {
            if(!preg_match('/^(?:ثبت\s+)?('.$alternatives.')\s+دستور\s+«(.+)»[؟.]?$/u',$first,$m)) return null;
        }
        $kind=$labels[$m[1]];
        $reference=trim($m[2]);
        if ($reference==='' || mb_strlen($reference)>191) return null;
        return compact('kind','reference','parts');
    }

    public function allowed(User $actor,int $company): bool
    {
        return $actor->is_active && $actor->can('management-secretariat-assistant.access')
            && $actor->can('management-secretariat-dashboard.access') && $this->access->membership($actor,$company)!==null;
    }

    private function statuses(string $kind): array
    {
        return match($kind) {
            'receive'=>[Status::Issued],
            'start'=>[Status::Received,Status::Returned,Status::Blocked],
            'submit'=>[Status::InProgress,Status::Returned],
            'approve','return'=>[Status::AwaitingReview],
            'extension'=>[Status::Issued,Status::Received,Status::InProgress,Status::Blocked,Status::Returned],
            'progress','blocker'=>[Status::InProgress,Status::Blocked,Status::Returned],
            default=>[],
        };
    }

    private function actorEligible(User $actor,int $company,ManagementDirective $record,string $kind): bool
    {
        if(!$this->allowed($actor,$company) || (int)$record->company_id!==$company || !$this->access->canView($actor,$record)) return false;
        if(!in_array($kind,self::REVIEW_KINDS,true)) return (int)$record->assigned_to===(int)$actor->id;
        $role=$this->access->membership($actor,$company)?->role;
        if(!$role?->canIssue()) return false;
        $issuer=(int)$record->issued_by===(int)$actor->id && $role===$record->issuer_role;
        return $issuer || ($kind==='return' && (int)$record->supervisor_id===(int)$actor->id);
    }

    /** Narrow an already-visible organization query to the actor's current action scope. */
    private function narrow(Builder $query,User $actor,int $company,string $kind): void
    {
        $query->whereIn('status',array_map(fn($status)=>$status->value,$this->statuses($kind)));
        if(!in_array($kind,self::REVIEW_KINDS,true)) {
            $query->where('assigned_to',$actor->id);
            return;
        }
        $role=$this->access->membership($actor,$company)?->role;
        if(!$role?->canIssue()) { $query->whereRaw('1 = 0'); return; }
        $query->where(function (Builder $q) use ($actor,$role,$kind): void {
            $q->where(fn(Builder $issuer)=>$issuer->where('issued_by',$actor->id)->where('issuer_role',$role->value));
            if($kind==='return') $q->orWhere('supervisor_id',$actor->id);
        });
    }

    public function availableKinds(User $actor,int $company): array
    {
        if(!$this->allowed($actor,$company))return [];
        return array_filter(self::KINDS,function($kind)use($actor,$company): bool {
            $q=$this->access->visible($actor)->where('company_id',$company);
            $this->narrow($q,$actor,$company,$kind);
            return $q->exists();
        },ARRAY_FILTER_USE_KEY);
    }

    /** Live, read-only priorities shown on opening the conversation. */
    public function briefing(User $actor,int $company): array
    {
        if(!$this->allowed($actor,$company)) return [];
        $entries=[];
        foreach(['receive'=>'دستور منتظر دریافت شما','start'=>'دستور آماده شروع شما','approve'=>'نتیجه منتظر تأیید نهایی شما'] as $kind=>$label) {
            $q=$this->access->visible($actor)->where('company_id',$company);
            $this->narrow($q,$actor,$company,$kind);
            $count=$q->count();
            if($count>0)$entries[]=['kind'=>$kind,'label'=>$label,'count'=>$count];
        }
        return $entries;
    }

    /** Existing ACL and current state govern available actions on an evidence card. */
    public function actionsFor(User $actor,int $company,ManagementDirective $record): array
    {
        return array_filter(self::KINDS,fn($kind)=>in_array($record->status,$this->statuses($kind),true)
            && $this->actorEligible($actor,$company,$record,$kind),ARRAY_FILTER_USE_KEY);
    }

    public function candidates(User $actor,int $company,array $draft): Collection
    {
        if (!$this->allowed($actor,$company)) return new Collection;
        $kind=$draft['kind'];
        if($draft['reference']==='') {
            $q=$this->access->visible($actor)->where('company_id',$company);
            $this->narrow($q,$actor,$company,$kind);
            return $q->orderByDesc('id')->limit(10)->get();
        }
        return new Collection($this->lookup->find($actor,$company,$draft['reference'],false,fn(Builder $q)=>$this->narrow($q,$actor,$company,$kind))
            ->filter(fn($r)=>$this->actorEligible($actor,$company,$r,$kind) && in_array($r->status,$this->statuses($kind),true))->values()->all());
    }

    public function receiptRecord(User $actor,int $company,string $id,string $kind): ?ManagementDirective
    {
        if(!isset(self::KINDS[$kind])||!Str::isUuid($id)||!$this->allowed($actor,$company))return null;
        $record=$this->access->visible($actor)->where('company_id',$company)->where('public_id',$id)->first();
        return $record&&$this->actorEligible($actor,$company,$record,$kind)?$record:null;
    }

    public function begin(User $actor,int $company,array $request): array
    {
        abort_unless($this->allowed($actor,$company)&&isset(self::KINDS[$request['kind']]),403);
        $draft=['id'=>(string)Str::uuid(),'revision'=>(string)Str::uuid(),'actor'=>(int)$actor->id,'company'=>$company,
            'expires'=>now()->addMinutes(30)->timestamp,'kind'=>$request['kind'],'reference'=>$request['reference'],'values'=>[],'notice'=>''];
        $candidates=$this->candidates($actor,$company,$draft);
        if($request['reference']!==''&&$candidates->count()===1) $draft=$this->bind($draft,$candidates->first());
        if($request['reference']!==''&&$candidates->isEmpty()) $draft['notice']='دستور قابل اقدام با این عنوان و وضعیت در کارتابل مجاز شما پیدا نشد.';
        $draft=$this->applyLabels($draft,implode('؛',$request['parts']??[]));
        return $draft;
    }

    public function valid(User $actor,int $company,mixed $draft): bool
    {
        return is_array($draft)&&($draft['actor']??null)===(int)$actor->id&&($draft['company']??null)===$company
            && is_string($draft['id']??null)&&Str::isUuid($draft['id'])&&is_string($draft['revision']??null)
            && isset(self::KINDS[$draft['kind']??''])&&($draft['expires']??0)>now()->timestamp&&$this->allowed($actor,$company);
    }

    private function revision(array $draft): array
    {
        $draft['revision']=(string)Str::uuid();$draft['expires']=now()->addMinutes(30)->timestamp;
        return $draft;
    }

    private function bind(array $draft,ManagementDirective $record): array
    {
        $draft['target']=$record->public_id;
        $draft['version']=['status'=>$record->status->value,'progress'=>$record->progress,'due'=>$record->due_at?->toIso8601String(),
            'event'=>(int)$record->events()->max('id'),'title'=>$record->title];
        return $draft;
    }

    public function choose(User $actor,int $company,array $draft,string $id): array
    {
        abort_unless($this->valid($actor,$company,$draft)&&$this->stage($draft)==='target',403);
        $record=$this->candidates($actor,$company,$draft)->firstWhere('public_id',$id);
        abort_unless($record,404);
        $draft['notice']='';
        $draft=$this->bind($draft,$record);
        if($draft['kind']==='extension' && !empty($draft['values']['due_at']) && $record->due_at && Carbon::parse($draft['values']['due_at'])->lte($record->due_at)) {
            unset($draft['values']['due_at']);$draft['invalid']['due_at']='مهلت پیشنهادی باید بعد از مهلت فعلی باشد.';$draft['notice']=$draft['invalid']['due_at'];
        }
        return $this->revision($draft);
    }

    public function stage(array $draft): string
    {
        if(empty($draft['target'])) return 'target';
        if(in_array($draft['kind'],self::SIMPLE_KINDS,true)) return 'ready';
        if(isset($draft['editing'])) return $draft['editing'];
        if($draft['kind']==='extension' && !isset($draft['values']['due_at'])) return 'due_at';
        if(in_array($draft['kind'],self::PROGRESS_KINDS,true) && !array_key_exists('progress',$draft['values'])) return 'progress';
        if(empty($draft['values']['note'])) return 'note';
        if(!empty($draft['invalid'])) return (string)array_key_first($draft['invalid']);
        return 'ready';
    }

    private function applyLabels(array $draft,string $text): array
    {
        if(in_array($draft['kind'],self::SIMPLE_KINDS,true)) {
            if(trim($text)!=='') $draft['notice']='این عملیات فقط تغییر وضعیت مشخص‌شده را ثبت می‌کند؛ متن اضافی ذخیره نمی‌شود.';
            return $draft;
        }
        foreach(preg_split('/[؛;\r\n]+/u',$text)?:[] as $part) {
            if(preg_match('/^\s*(?:اصلاح\s+)?(درصد|پیشرفت|گزارش|شرح|دلیل|مهلت|موعد)\s*[:：]\s*(.+)$/us',$part,$m)) {
                $field=match($m[1]){'درصد','پیشرفت'=>'progress','مهلت','موعد'=>'due_at',default=>'note'};
                $draft=$this->apply($draft,$field,trim($m[2]));
            }
        }
        return $draft;
    }

    public function advance(User $actor,int $company,array $draft,string $message): array
    {
        abort_unless($this->valid($actor,$company,$draft),403);
        $draft['notice']='';$text=trim($message);$q=$this->normalize($text);
        if(preg_match('/^(لغو|انصراف|بی خیال|کنسل(?: کن)?)[؟.!]*$/u',$q)) {
            $draft['cancelled']=true;return $this->revision($draft);
        }
        if($this->stage($draft)==='target') {
            $reference=preg_replace('/^(?:عنوان|شناسه)\s*[:：]\s*/u','',$q)??$q;
            if($reference===''||mb_strlen($reference)>191) { $draft['notice']='عنوان یا شناسه معتبر را وارد کنید.';return $this->revision($draft); }
            $draft['reference']=$reference;$candidates=$this->candidates($actor,$company,$draft);
            if($candidates->count()===1)$draft=$this->bind($draft,$candidates->first());
            if($candidates->isEmpty())$draft['notice']='دستور قابل اقدام در کارتابل شما پیدا نشد.';
            return $this->revision($draft);
        }
        if(preg_match('/^(?:اصلاح\s+)?(?:درصد|پیشرفت|گزارش|شرح|دلیل|مهلت|موعد)\s*[:：]/u',$q)) {
            $draft=$this->applyLabels($draft,$text);
        } elseif($this->stage($draft)==='ready') {
            $draft['notice']='برای ثبت واقعی، پیش‌نمایش را با دکمه تأیید نهایی ثبت کنید.';
        } else $draft=$this->apply($draft,$this->stage($draft),$text);
        return $this->revision($draft);
    }

    private function apply(array $draft,string $field,string $text): array
    {
        $q=$this->normalize($text);$error=null;$value=null;
        if($field==='progress' && in_array($draft['kind'],self::PROGRESS_KINDS,true)) {
            if(!preg_match('/^(?:پیشرفت\s*)?(\d{1,3})\s*(?:درصد|٪|%)?$/u',$q,$m)||(int)$m[1]>99) {
                $error='درصد پیشرفت باید عدد ۰ تا ۹۹ باشد. برای ارسال نهایی ۱۰۰٪ از گردش‌کار بررسی نهایی دستور استفاده کنید.';
            } else $value=(int)$m[1];
        } elseif($field==='due_at' && $draft['kind']==='extension') {
            try {
                if(preg_match('/^(امروز|فردا|پس فردا|\d{4}\/\d{1,2}\/\d{1,2})$/u',$q)) {
                    $draft['date_hint']=$q;throw ValidationException::withMessages(['question'=>'روز مشخص شد؛ ساعت دقیق موعد پیشنهادی را بفرمایید.']);
                }
                if(!empty($draft['date_hint']) && preg_match('/^(?:ساعت\s*)?\d{1,2}(?::\d{2})?$/u',$q))$q=$draft['date_hint'].' '.$q;
                $value=app(SecretariatDirectiveAgent::class)->parseDueDate($q);
                $date=Carbon::parse($value);
                if(!$date->isFuture() || (!empty($draft['version']['due'])&&$date->lte(Carbon::parse($draft['version']['due']))))
                    throw ValidationException::withMessages(['question'=>'مهلت پیشنهادی باید در آینده و بعد از مهلت فعلی باشد.']);
                unset($draft['date_hint']);
            } catch(ValidationException $e){$error=$e->validator->errors()->first();}
        } elseif($field==='note' && !in_array($draft['kind'],self::SIMPLE_KINDS,true)) {
            $limit=$draft['kind']==='extension'?4000:12000;
            if(trim($text)===''||mb_strlen($text)>$limit)$error='شرح یا دلیل معتبر لازم است.';
            else $value=trim($text);
        } else $error='این فیلد برای نوع عملیات انتخاب‌شده قابل استفاده نیست.';
        if($error) {$draft['notice']=$error;$errorField=($field==='progress'&&!in_array($draft['kind'],self::PROGRESS_KINDS,true))||($field==='due_at'&&$draft['kind']!=='extension')?'note':$field;$draft['invalid'][$errorField]=$error;}
        else {$draft['values'][$field]=$value;unset($draft['invalid'][$field]);if(($draft['editing']??null)===$field)unset($draft['editing']);}
        return $draft;
    }

    public function edit(User $actor,int $company,array $draft,string $field): array
    {
        $fields=match($draft['kind']??null) {
            'extension'=>['due_at','note'],
            'progress','blocker'=>['progress','note'],
            'submit','approve','return'=>['note'],
            default=>[],
        };
        abort_unless($this->valid($actor,$company,$draft)&&in_array($field,$fields,true),403);
        $draft['editing']=$field;$draft['notice']='';
        return $this->revision($draft);
    }

    public function prompt(array $draft): string
    {
        $prompt=match($this->stage($draft)) {
            'target'=>'دستور درست را از کارتابل مجاز خود انتخاب کنید یا عنوان دقیق/شناسه را بنویسید.',
            'progress'=>'درصد پیشرفت واقعی چند است؟ عددی بین ۰ تا ۹۹ وارد کنید.',
            'due_at'=>'مهلت پیشنهادی جدید را به شمسی یا با عبارت فردا ساعت ۱۶:۳۰ وارد کنید؛ تمدید باید بعد از مهلت فعلی باشد.',
            'note'=>match($draft['kind']) {
                'extension'=>'علت درخواست تمدید چیست؟',
                'submit'=>'نتیجه نهایی کار و مدرک یا توضیح تحویل چیست؟ شرح مستند بنویسید.',
                'approve'=>'دلیل تأیید نهایی و بستن دستور را ثبت کنید.',
                'return'=>'چه اصلاحی لازم است؟ توضیح مشخص برای مسئول اجرا بنویسید.',
                default=>'چه کاری انجام داده‌اید یا چه مانعی به وجود آمده؟ شرح مستند بنویسید.',
            },
            default=>'پیش‌نمایش عملیات آماده است. تا تأیید نهایی، هیچ تغییری ثبت نمی‌شود.',
        };
        return ($draft['notice']?$draft['notice'].' ':'').$prompt;
    }

    public function current(User $actor,int $company,array $draft): ?ManagementDirective
    {
        if(!$this->valid($actor,$company,$draft)||empty($draft['target'])) return null;
        $r=$this->access->visible($actor)->where('company_id',$company)->where('public_id',$draft['target'])->first();
        return $r && $this->actorEligible($actor,$company,$r,$draft['kind'])?$r:null;
    }

    public function stale(?ManagementDirective $record,array $draft,bool $currentRead=false): bool
    {
        if(!$record)return true;
        $v=$draft['version'];
        // In the execution transaction, use a locking current read rather than
        // a repeatable-read snapshot. Concurrent same-operation retries must
        // observe the event committed while they were waiting for this directive.
        $events=$record->events()->orderByDesc('id');
        if($currentRead)$events->lockForUpdate();
        $lastEvent=(int)$events->value('id');
        return $record->status->value!==$v['status']||$record->progress!==$v['progress']||$record->due_at?->toIso8601String()!==$v['due']
            ||$lastEvent!==$v['event']||$record->title!==$v['title'];
    }

    public function preview(array $draft): array
    {
        $rows=[];$v=$draft['values'];
        if(isset($v['progress']))$rows[]=['field'=>'progress','label'=>'پیشرفت','value'=>$v['progress'].'٪'];
        if(isset($v['due_at']))$rows[]=['field'=>'due_at','label'=>'مهلت پیشنهادی','value'=>Jalalian::fromCarbon(Carbon::parse($v['due_at'])->timezone('Asia/Tehran'))->format('Y/m/d H:i')];
        if(isset($v['note']))$rows[]=['field'=>'note','label'=>match($draft['kind']) {'extension'=>'دلیل تمدید','submit'=>'نتیجه نهایی','approve'=>'دلیل تأیید','return'=>'شرح اصلاح موردنیاز',default=>'شرح گزارش'},'value'=>$v['note']];
        return $rows;
    }

    /** Serialize with the existing directive lock; an event token makes retry exactly-once. */
    public function execute(User $actor,int $company,array $draft): array
    {
        abort_unless($this->valid($actor,$company,$draft)&&$this->stage($draft)==='ready'&&!($draft['cancelled']??false),403);
        return DB::transaction(function()use($actor,$company,$draft): array {
            $fresh=User::findOrFail($actor->id);
            $record=$this->access->visible($fresh)->where('company_id',$company)->where('public_id',$draft['target'])->lockForUpdate()->firstOrFail();
            abort_unless($this->actorEligible($fresh,$company,$record,$draft['kind']),403);
            $kind=$draft['kind'];$event=['receive'=>'received','start'=>'started','submit'=>'submitted_for_review','approve'=>'closed','return'=>'returned_for_correction','progress'=>'progress_reported','blocker'=>'blocker_reported','extension'=>'extension_requested'][$kind];
            $operation=$draft['id'];
            if($record->events()->where('actor_id',$fresh->id)->where('event_type',$event)->where('metadata->agent_operation_id',$operation)->lockForUpdate()->first())return ['record'=>$record,'created'=>false];
            if($this->stale($record,$draft,true)||!in_array($record->status,$this->statuses($kind),true))throw ValidationException::withMessages(['question'=>'وضعیت دستور پس از تهیه پیش‌نمایش تغییر کرده است. پیش‌نویس را لغو و دوباره وضعیت فعلی را بررسی کنید.']);
            $v=$draft['values'];$workflow=app(DirectiveWorkflow::class);
            if($kind==='extension') {
                $date=Carbon::parse($v['due_at']);
                if(!$date->isFuture()||($record->due_at&&$date->lte($record->due_at)))throw ValidationException::withMessages(['question'=>'مهلت پیشنهادی دیگر معتبر نیست.']);
                $result=$workflow->requestExtension($fresh,$record,$v['due_at'],$v['note'],$operation);
            } else {
                $result=match($kind) {
                    'receive'=>$workflow->receive($fresh,$record,$operation),
                    'start'=>$workflow->start($fresh,$record,$operation),
                    'submit'=>$workflow->submit($fresh,$record,$v['note'],$operation),
                    'approve','return'=>$workflow->review($fresh,$record,$kind==='approve',$v['note'],$operation),
                    'progress','blocker'=>$workflow->report($fresh,$record,$v['note'],$v['progress'],$kind==='blocker',$operation),
                };
            }
            return ['record'=>$result,'created'=>true];
        },3);
    }
}
