<?php

namespace App\Domain\ManagementSecretariat;

use App\Domain\Ai\AssistantUsage;
use App\Models\AiProvider;
use App\Models\SecretariatAiRun;
use App\Models\SecretariatAiSetting;
use App\Models\User;
use App\Models\SecretariatAgendaEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class SecretariatAssistant
{
    public function __construct(private readonly DirectiveAccess $access,private readonly DirectiveDashboard $dashboard,private readonly DirectiveReportQuery $report) {}

    /** Only canonical focus/period and aggregated counts ever reach the model. */
    public function focus(string $question): string
    {
        $question=strtr($question,['ي'=>'ی','ك'=>'ک','‌'=>' ']);
        foreach (['overdue'=>['عقب','معوق','گذشته'],'critical'=>['بحرانی','فوری'],'review_mine'=>['تأیید','تایید','بررسی نهایی'],'blocked'=>['مانع','مسدود'],'commission'=>['کمیسیون'],'closed'=>['تمام','بسته','انجام شده'],'upcoming'=>['پیش رو','آینده','هفته بعد'],'without_report'=>['بدون گزارش','بی گزارش'],'missing'=>['بدون مسئول','بدون مهلت'],'open'=>['دستورهای باز','کارهای باز']] as $focus=>$words) {
            foreach ($words as $word) { if (str_contains($question,$word)) { return $focus; } }
        }
        return 'all';
    }

    /** Evidence is freshly queried on behalf of exactly this authenticated user. No writes. */
    public function evidence(User $user,int $company,string $question,array $filters=[]): array
    {
        abort_unless($this->access->membership($user,$company),403);
        Validator::make(['question'=>$question],['question'=>'nullable|string|max:500'])->validate();
        $focus=$this->focus($question);
        $filters['company']=$company;
        $scopeWarnings=[];
        $names=$this->choices($user,$company);
        foreach (['department'=>'واحد','assignee'=>'مسئول'] as $field=>$label) {
            if (! empty($filters[$field])) {
                abort_unless(array_key_exists((int)$filters[$field],$names[$field]),403);
                continue;
            }
            $matches=[];
            foreach($names[$field] as $id=>$name) {
                $normalized=$this->normalize($name);
                if (mb_strlen($normalized)>=3 && str_contains($this->normalize($question),$normalized)) { $matches[]=$id; }
            }
            if (count($matches)===1) { $filters[$field]=$matches[0]; }
            elseif(count($matches)>1) { $scopeWarnings[]="نام {$label} مبهم است؛ برای گزارش دقیق، فیلتر مشخص را انتخاب کنید."; }
        }
        $filters['state']=match($focus) { 'overdue','critical','review_mine','blocked','closed','open'=>$focus, default=>'all' };
        $snapshot=$this->dashboard->snapshot($user,$company,$filters);
        $rows=match($focus) {
            'upcoming'=>$snapshot['upcoming'],
            'overdue'=>$snapshot['overdue_rows'],
            default=>$snapshot['recent']->take(15),
        };
        if ($focus==='commission') {
            $rows=$this->report->base($user,$filters)->whereIn('id',SecretariatAgendaEntry::select('directive_id'))
                ->with(['assignee','department','issuer'])->latest('id')->limit(15)->get();
        } elseif ($focus==='without_report') {
            $rows=$this->report->open($this->report->base($user,$filters))->whereIn('status',['received','in_progress','blocked','returned'])
                ->whereDoesntHave('events',fn($q)=>$q->whereIn('event_type',['progress_reported','blocker_reported','submitted_for_review']))
                ->with(['assignee','department','issuer'])->latest('id')->limit(15)->get();
        } elseif ($focus==='missing') {
            $rows=$this->report->open($this->report->base($user,$filters))->where(fn($q)=>$q->whereNull('assigned_to')->orWhereNull('due_at'))
                ->with(['assignee','department','issuer'])->latest('id')->limit(15)->get();
        }
        $metrics=array_intersect_key($snapshot,array_flip(['open','new','in_progress','overdue','critical','review','closed','ontime','ontime_denominator','ontime_rate','matching','registered','cancelled','draft','awaiting_commission','awaiting_review','missing_assignee','missing_deadline','without_report','returned_events','completion_hours','delay_hours','review_hours']));
        $metrics['blocked']=$this->report->base($user,$filters)->where('status','blocked')->count();
        $metrics['agenda_queued']=(int)$snapshot['commissions']->sum('queued_count');
        $metrics['agenda_attached']=(int)$snapshot['commissions']->sum('attached_count');
        $metrics['agenda_finalized']=(int)$snapshot['commissions']->sum('final_count');
        $metrics['upcoming_list_count']=$snapshot['upcoming']->count();
        $summary="در محدوده گزارش: {$metrics['open']} دستور باز، {$metrics['overdue']} معوق، {$metrics['critical']} بحرانی، {$metrics['review']} منتظر تأیید شما و {$metrics['closed']} بسته ثبت شده‌اند.";
        if ($metrics['ontime_denominator']>0) { $summary.=" نرخ اتمام به‌موقع {$metrics['ontime_rate']}٪ از {$metrics['ontime_denominator']} دستور دارای موعد است."; }
        $scopeNote=implode('، ',array_filter([isset($filters['department'])?'واحد: '.($names['department'][$filters['department']]??'—'):null,isset($filters['assignee'])?'مسئول: '.($names['assignee'][$filters['assignee']]??'—'):null]))?:'همه دستورهای مجاز سازمان';
        return compact('focus','metrics','summary','rows','scopeNote','scopeWarnings')+['snapshot'=>$snapshot,'scopeFiltered'=>!empty($filters['department'])||!empty($filters['assignee'])];
    }

    private function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/u',' ',strtr($value,['ي'=>'ی','ك'=>'ک','‌'=>' ']))??'');
    }
    public function choices(User $user,int $company): array
    {
        abort_unless($this->access->membership($user,$company),403);
        $base=$this->access->visible($user)->where('company_id',$company);
        $result=[];
        foreach(['department'=>'department_id','assignee'=>'assigned_to'] as $relation=>$column) {
            $result[$relation]=(clone $base)->whereNotNull($column)->select($column)->distinct()->with($relation)->get()
                ->filter(fn($record)=>$record->{$relation}!==null)->mapWithKeys(fn($record)=>[$record->{$column}=>$record->{$relation}->name])->all();
        }
        return $result;
    }

    /** No action tools, free-form question, directive text, identity, or organizational identifiers are transmitted. */
    public function analyze(User $user,int $company,string $question,array $filters=[]): array
    {
        $e=$this->evidence($user,$company,$question,$filters);
        $fallback=['status'=>'local','suggestion'=>null];
        $provider=AiProvider::active();
        if (! $provider) { return $e+$fallback+['reason'=>'provider_unavailable']; }
        if (app(AssistantUsage::class)->isOverCap()) { return $e+$fallback+['reason'=>'global_cap']; }
        if (! SecretariatAiSetting::where('company_id',$company)->where('is_enabled',true)->exists()) { return $e+$fallback+['reason'=>'policy_disabled']; }
        $run=DB::transaction(function () use ($user,$company,$e) {
            $setting=SecretariatAiSetting::where('company_id',$company)->lockForUpdate()->first();
            if (! $setting?->is_enabled || ! $this->access->membership($user,$company)) { return null; }
            $count=SecretariatAiRun::where('company_id',$company)->where('user_id',$user->id)
                ->where('created_at','>=',now()->timezone('Asia/Tehran')->startOfDay())->count();
            if ($count >= $setting->daily_limit) { return null; }
            return SecretariatAiRun::forceCreate(['company_id'=>$company,'user_id'=>$user->id,'status'=>'started','focus'=>$e['focus']]);
        });
        if (! $run) { return $e+$fallback+['reason'=>'limit_or_policy']; }
        try {
            $message=$provider->chatCompletion([
                ['role'=>'system','content'=>'شما دبیر پیگیری مدیریت هستید. فقط با اعداد داده‌شده سه پیشنهاد عمومی و کوتاه برای اولویت‌بندی بدهید. افراد، علت تأخیر، اسناد و نتیجه‌ای که در داده نیست اختراع نکنید. هیچ اقدامی انجام ندهید. پاسخ فارسی و بدون HTML.'],
                ['role'=>'user','content'=>json_encode(['focus'=>$e['focus'],'metrics'=>$e['metrics']],JSON_THROW_ON_ERROR)],
            ]);
            $text=is_string($message['content'] ?? null) ? trim($message['content']) : '';
            $run->forceFill(['status'=>$text===''?'empty':'completed','prompt_tokens'=>max(0,(int)($provider->lastUsage['prompt_tokens']??0)),
                'completion_tokens'=>max(0,(int)($provider->lastUsage['completion_tokens']??0))])->save();
            abort_unless($this->access->membership($user,$company),403);
            return $e+['status'=>$text===''?'local':'ai','suggestion'=>$text===''?null:mb_substr($text,0,5000),'reason'=>$text===''?'empty':'completed'];
        } catch (\Illuminate\Auth\Access\AuthorizationException|\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            throw $exception;
        } catch (\Throwable) {
            $run->forceFill(['status'=>'failed'])->save();
            return $e+$fallback+['reason'=>'provider_failed'];
        }
    }
}
