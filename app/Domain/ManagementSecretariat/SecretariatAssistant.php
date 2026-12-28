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
        return SecretariatQuestion::focus($question);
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
        // Keep the dashboard cohort separate from the exact list answering the question.
        $filters['state']='all';
        $snapshot=$this->dashboard->snapshot($user,$company,$filters);
        $base=$this->report->base($user,$filters);
        $open=$this->report->open(clone $base);
        $now=now()->timezone('Asia/Tehran');
        $dueRange=match($focus) {
            'due_today'=>[$now->copy()->startOfDay(),$now->copy()->endOfDay()],
            'due_tomorrow'=>[$now->copy()->addDay()->startOfDay(),$now->copy()->addDay()->endOfDay()],
            'due_day_after'=>[$now->copy()->addDays(2)->startOfDay(),$now->copy()->addDays(2)->endOfDay()],
            'due_this_week'=>[$now->copy()->startOfWeek(\Illuminate\Support\Carbon::SATURDAY),$now->copy()->endOfWeek(\Illuminate\Support\Carbon::FRIDAY)],
            'due_next_week'=>[$now->copy()->startOfWeek(\Illuminate\Support\Carbon::SATURDAY)->addWeek(),$now->copy()->endOfWeek(\Illuminate\Support\Carbon::FRIDAY)->addWeek()],
            'upcoming'=>[$now->copy(),$now->copy()->addDays(7)],
            default=>null,
        };
        $matched=match($focus) {
            'overdue'=>(clone $open)->whereNotNull('due_at')->where('due_at','<',now()),
            'critical'=>(clone $open)->where('priority','critical'),
            'urgent'=>(clone $open)->where('priority','urgent'),
            'review_mine'=>(clone $base)->where('issued_by',$user->id)->where('status','awaiting_review'),
            'blocked'=>(clone $open)->where('status','blocked'),
            'closed'=>(clone $base)->where('status','closed'),
            'open'=>clone $open,
            'new'=>(clone $open)->where('status','issued'),
            'in_progress'=>(clone $open)->where('status','in_progress'),
            'commission'=>(clone $base)->whereIn('id',SecretariatAgendaEntry::select('directive_id')),
            'without_report'=>(clone $open)->whereIn('status',['received','in_progress','blocked','returned'])
                ->whereDoesntHave('events',fn($q)=>$q->whereIn('event_type',['progress_reported','blocker_reported','submitted_for_review'])),
            'missing_assignee'=>(clone $open)->whereNull('assigned_to'),
            'missing_deadline'=>(clone $open)->whereNull('due_at'),
            default=>$dueRange?(clone $open)->whereBetween('due_at',array_map(fn($date)=>$date->timezone(config('app.timezone','Asia/Tehran')),$dueRange)):clone $base,
        };
        $matching=(clone $matched)->count();
        $rows=(clone $matched)->with(['assignee','department','issuer']);
        if ($dueRange || $focus==='overdue') { $rows->orderBy('due_at'); }
        $rows=$rows->orderByDesc('id')->limit(30)->get();
        $label=SecretariatQuestion::label($focus);
        $scopeAmbiguous=!empty($scopeWarnings);
        $groups=[];
        $normalized=SecretariatQuestion::normalize($question);
        if (preg_match('/(کدام واحد|کدوم واحد|واحدها|واحد های|واحدهای|به تفکیک واحد)/u',$normalized)) {
            $groups=(clone $matched)->selectRaw('department_id, COUNT(*) AS total')->groupBy('department_id')->with('department')->orderByDesc('total')->limit(20)->get()->map(fn($row)=>['name'=>$row->department?->name??'بدون واحد','total'=>(int)$row->total])->all();
        } elseif (preg_match('/(چه کسانی|چه کسی|کدام کارمند|کدوم کارمند|چه افرادی|به تفکیک مسئول|کدام مسئول|کدوم مسئول)/u',$normalized)) {
            $groups=(clone $matched)->selectRaw('assigned_to, COUNT(*) AS total')->groupBy('assigned_to')->with('assignee')->orderByDesc('total')->limit(20)->get()->map(fn($row)=>['name'=>$row->assignee?->name??'بدون مسئول','total'=>(int)$row->total])->all();
        }
        $metrics=array_intersect_key($snapshot,array_flip(['open','new','in_progress','overdue','critical','review','closed','ontime','ontime_denominator','ontime_rate','matching','registered','cancelled','draft','awaiting_commission','awaiting_review','missing_assignee','missing_deadline','without_report','returned_events','completion_hours','delay_hours','review_hours']));
        $metrics['blocked']=$this->report->base($user,$filters)->where('status','blocked')->count();
        $metrics['agenda_queued']=(int)$snapshot['commissions']->sum('queued_count');
        $metrics['agenda_attached']=(int)$snapshot['commissions']->sum('attached_count');
        $metrics['agenda_finalized']=(int)$snapshot['commissions']->sum('final_count');
        $metrics['upcoming_list_count']=$snapshot['upcoming']->count();
        $metrics['matching']=$matching;
        if ($focus==='all') {
            $summary="در محدوده گزارش: {$metrics['open']} دستور باز، {$metrics['overdue']} معوق، {$metrics['critical']} بحرانی، {$metrics['review']} منتظر تأیید شما و {$metrics['closed']} بسته ثبت شده‌اند.";
            if ($metrics['ontime_denominator']>0) { $summary.=" نرخ اتمام به‌موقع {$metrics['ontime_rate']}٪ از {$metrics['ontime_denominator']} دستور دارای موعد است."; }
        } else {
            $summary=$matching ? "{$matching} {$label} پیدا کردم." : "در محدوده دسترسی و فیلترهای انتخابی شما، هیچ {$label} وجود ندارد.";
            if ($dueRange) {
                $dateLabel=\Morilog\Jalali\Jalalian::fromCarbon($dueRange[0]->copy()->timezone('Asia/Tehran'))->format('Y/m/d');
                if (!$dueRange[0]->isSameDay($dueRange[1])) { $dateLabel.=' تا '.\Morilog\Jalali\Jalalian::fromCarbon($dueRange[1]->copy()->timezone('Asia/Tehran'))->format('Y/m/d'); }
                $summary.=" (سررسید شمسی: {$dateLabel})";
            }
        }
        if ($scopeAmbiguous) {
            $summary='برای جلوگیری از پاسخ اشتباه، نام واحد یا مسئول را دقیق مشخص کنید. هیچ نتیجه کلی به‌جای محدوده مبهم نمایش داده نمی‌شود.';
            $matching=0; $rows=collect(); $groups=[];
        }
        $scopeNote=implode('، ',array_filter([isset($filters['department'])?'واحد: '.($names['department'][$filters['department']]??'—'):null,isset($filters['assignee'])?'مسئول: '.($names['assignee'][$filters['assignee']]??'—'):null]))?:'همه دستورهای مجاز سازمان';
        return compact('focus','metrics','summary','rows','scopeNote','scopeWarnings','matching','label','groups','scopeAmbiguous')+['snapshot'=>$snapshot,'scopeFiltered'=>!empty($filters['department'])||!empty($filters['assignee'])];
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
        if ($e['scopeAmbiguous']??false) { return $e+$fallback+['reason'=>'ambiguous_scope']; }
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
                ['role'=>'user','content'=>json_encode(['focus'=>$e['focus'],'metrics'=>$e['focus']==='all'?$e['metrics']:['matching'=>$e['matching']]],JSON_THROW_ON_ERROR)],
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
