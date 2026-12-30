<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\ManagementDirective;
use App\Models\SecretariatBaleAction as Action;
use App\Models\SecretariatBaleSetting as Setting;
use App\Models\User;
use App\Models\SecretariatCommission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SecretariatBaleActions
{
    public function __construct(private readonly DirectiveAccess $access,private readonly DirectiveWorkflow $workflow,private readonly DirectiveCreator $creator,private readonly CommissionAgenda $agenda) {}

    private const NEW_KINDS=['approve','return','extend','approveextension','rejectextension','reassign'];

    private function webKind(string $kind): string
    {
        return match($kind) {'extend'=>'extension','approveextension'=>'extension_approve','rejectextension'=>'extension_reject',default=>$kind};
    }

    private function allowNew(User $user,Setting $setting,ManagementDirective $directive,string $kind): bool
    {
        return array_key_exists($this->webKind($kind),app(SecretariatWorkAgent::class)->actionsFor($user,(int)$setting->company_id,$directive));
    }

    /** IDs only; no directive title, employee name or content is disclosed. */
    public function decisions(User $user,Setting $setting): string
    {
        if(!$setting->is_enabled)return 'دسترسی ندارید.';
        $agent=app(SecretariatWorkAgent::class);
        $items=[];
        foreach(['approve'=>'بررسی نهایی','return'=>'برگشت برای اصلاح','extension_approve'=>'تصمیم تمدید'] as $kind=>$label) {
            foreach($agent->candidates($user,(int)$setting->company_id,['kind'=>$kind,'reference'=>'']) as $row) {
                $items[$row->public_id][$kind]=$label;
            }
        }
        if(!$items)return 'مورد مجاز منتظر تصمیم در دسترس نیست.';
        $lines=[];
        foreach(array_slice($items,0,20,true) as $id=>$labels)$lines[]=$id.' · '.implode('، ',$labels);
        return "موارد مجاز منتظر اقدام (شناسه، بدون جزئیات):
".implode("
",$lines);
    }

    /** An unambiguous exact UUID and same active organization are required. No AI writes. */
    public function propose(User $user,Setting $setting,string $command): ?string
    {
        abort_unless($setting->is_enabled && $this->access->membership($user,(int)$setting->company_id),403);
        $directive=null;$payload=[];$kind=null;
        if (preg_match('/^\/(receive|start) ([a-f0-9-]{36})$/D',$command,$match)) {
            [$unused,$kind,$uuid]=$match;
        } elseif (preg_match('/^\/(progress|block) ([a-f0-9-]{36}) (\d{1,2}) (.{1,350})$/usD',$command,$match)) {
            $kind=$match[1];$uuid=$match[2];$payload=['progress'=>(int)$match[3],'note'=>$match[4]];
        } elseif (preg_match('/^\/submit ([a-f0-9-]{36}) (.{1,350})$/usD',$command,$match)) {
            $kind='submit';$uuid=$match[1];$payload=['note'=>trim($match[2])];
        } elseif (preg_match('/^\/(approve|return) ([a-f0-9-]{36}) (.{1,350})$/usD',$command,$match)) {
            $kind=$match[1];$uuid=$match[2];$payload=['note'=>trim($match[3])];
        } elseif (preg_match('/^\/(extend|approveextension|rejectextension) ([a-f0-9-]{36}) ([^|]{1,35})\|(.{1,350})$/usD',$command,$match)) {
            $kind=$match[1];$uuid=$match[2];$payload=['due_at'=>DirectiveDates::parse(trim($match[3])),'note'=>trim($match[4])];
        } elseif (preg_match('/^\/reassign ([a-f0-9-]{36}) (\d{1,10}) (.{1,350})$/usD',$command,$match)) {
            $kind='reassign';$uuid=$match[1];$payload=['target'=>(int)$match[2],'note'=>trim($match[3])];
        } elseif (preg_match('/^\/issue (\d{1,10}) ([^|]{1,25})\|([^|]{1,100})\|([^|]{1,150})\|([^|]{1,150})$/uD',$command,$match)) {
            abort_unless($this->access->canIssue($user,(int)$setting->company_id),403);
            $target=User::find((int)$match[1]);
            abort_unless($target && $target->id!==$user->id && $this->access->membership($target,(int)$setting->company_id),403);
            $due=DirectiveDates::parse(trim($match[2]));
            abort_unless(\Illuminate\Support\Carbon::parse($due)->isFuture(),422);
            $kind='issue';$payload=['assigned_to'=>$target->id,'due_at'=>$due,'title'=>trim($match[3]),'description'=>trim($match[4]),'expected_result'=>trim($match[5])];
        } elseif (preg_match('/^\/refer (\d{1,10})\|([^|]{1,100})\|([^|]{1,150})\|([^|]{1,150})$/uD',$command,$match)) {
            abort_unless($this->access->canIssue($user,(int)$setting->company_id),403);
            $commission=SecretariatCommission::where('company_id',$setting->company_id)->where('is_active',true)->findOrFail((int)$match[1]);
            $kind='refer';$payload=['commission_id'=>$commission->id,'title'=>trim($match[2]),'description'=>trim($match[3]),'expected_result'=>trim($match[4])];
        } elseif (preg_match('/^\/draft ([^|]{1,100})\|([^|]{1,180})\|([^|]{1,180})$/uD',$command,$match)) {
            abort_unless($this->access->canIssue($user,(int)$setting->company_id),403);
            $kind='draft';$payload=['title'=>trim($match[1]),'description'=>trim($match[2]),'expected_result'=>trim($match[3])];
            if (in_array('',$payload,true)) { return null; }
        } else { return null; }
        if (in_array($kind,['draft','issue','refer'],true)) {
            foreach(['title','description','expected_result'] as $required) { if (trim((string)($payload[$required]??''))==='') { return null; } }
        } else {
            if (! Str::isUuid($uuid)) { return null; }
            $new=in_array($kind,self::NEW_KINDS,true);
            $directive=$this->access->visible($user)->where('company_id',$setting->company_id)->where('public_id',$uuid)
                ->when(!$new,fn($q)=>$q->where('assigned_to',$user->id))->first();
            if (!$directive||($new&&!$this->allowNew($user,$setting,$directive,$kind))) return null;
            if($new&&trim($payload['note']??'')==='')return null;
            if($kind==='extend') {
                $due=\Illuminate\Support\Carbon::parse($payload['due_at']);
                if(!$due->isFuture()||($directive->due_at&&$due->lte($directive->due_at)))return null;
            }
            if(in_array($kind,['approveextension','rejectextension'],true)) {
                $request=$this->workflow->pendingExtension($directive);
                $requested=$request?->metadata['requested_due_at']??null;
                if(!is_string($requested)||!\Illuminate\Support\Carbon::parse($requested)->equalTo(\Illuminate\Support\Carbon::parse($payload['due_at'])))return null;
                $payload['request_id']=$request->id;
            }
            if($kind==='reassign') {
                $target=User::find($payload['target']);
                if(!$target||!$target->is_active||!$this->access->membership($target,(int)$setting->company_id)||in_array((int)$target->id,[(int)$directive->issued_by,(int)$directive->assigned_to],true))return null;
            }
        }
        $code=bin2hex(random_bytes(12));
        Action::forceCreate(['company_id'=>$setting->company_id,'user_id'=>$user->id,'directive_id'=>$directive?->id,
            'bot_fingerprint'=>$setting->token_fingerprint,'code_hash'=>hash('sha256',$code),'kind'=>$kind,'payload'=>$payload,
            'event_version'=>$directive?(int)$directive->events()->max('id'):null,'expires_at'=>now()->addMinutes(5)]);
        $label=match($kind){
            'receive'=>'اعلام دریافت','start'=>'شروع اجرا','progress'=>'ثبت پیشرفت '.$payload['progress'].'٪','block'=>'اعلام مانع در '.$payload['progress'].'٪',
            'submit'=>'ارسال گزارش برای بررسی (نه مختومه‌کردن)','draft'=>'ایجاد پیش‌نویس محرمانه (نه صدور و نه ارجاع)',
            'issue'=>'صدور دستور محرمانه برای شناسه کارمند '.$payload['assigned_to'].' تا '.\Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($payload['due_at']))->format('Y/m/d H:i'),
            'refer'=>'ارجاع دستور محرمانه به شناسه کمیسیون '.$payload['commission_id'],
            'approve'=>'تأیید نهایی و مختومه‌کردن دستور','return'=>'برگشت نتیجه برای اصلاح',
            'extend'=>'ثبت درخواست تمدید بدون تغییر مهلت','approveextension'=>'پذیرش همان درخواست تمدید','rejectextension'=>'رد همان درخواست بدون تغییر مهلت',
            'reassign'=>'تغییر مسئول به شناسه '.$payload['target'].' بدون تغییر مهلت',
        };
        if (isset($payload['title'])) { $label.="؛ عنوان: ".$payload['title']; }
        if(in_array($kind,self::NEW_KINDS,true)) {
            $label.='؛ شناسه دستور: '.$directive->public_id;
            if(isset($payload['due_at']))$label.='؛ مهلت واردشده: '.\Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($payload['due_at'])->timezone('Asia/Tehran'))->format('Y/m/d H:i');
        }
        return "درخواست {$label} دریافت شد. اگر همین اقدام را تأیید می‌کنید، تا پنج دقیقه پیام زیر را ارسال کنید:\n/confirm {$code}\nدر غیر این صورت هیچ اقدامی انجام نمی‌شود.";
    }

    /** Confirmation, revalidation, change and audit commit together. */
    public function confirm(User $user,Setting $setting,string $code,?string $chat=null,?string $sender=null): string
    {
        if (! preg_match('/^[a-f0-9]{24}$/D',$code)) { return 'درخواست معتبر نیست.'; }
        try {
            return DB::transaction(function () use ($user,$setting,$code,$chat,$sender): string {
                $current=Setting::whereKey($setting->id)->lockForUpdate()->firstOrFail();
                abort_unless($current->is_enabled && $current->token_fingerprint===$setting->token_fingerprint && $this->access->membership($user,(int)$setting->company_id),403);
                if ($chat!==null || $sender!==null) {
                    $link=\App\Models\SecretariatBaleLink::where('company_id',$current->company_id)->where('user_id',$user->id)
                        ->where('chat_id',$chat)->where('bale_user_id',$sender)->whereNotNull('confirmed_at')->lockForUpdate()->first();
                    abort_unless($link,403);
                }
                $action=Action::where('company_id',$setting->company_id)->where('user_id',$user->id)->where('bot_fingerprint',$setting->token_fingerprint)
                    ->where('code_hash',hash('sha256',$code))->whereNull('consumed_at')->lockForUpdate()->first();
                if (! $action || $action->expires_at->isPast()) { return 'درخواست منقضی یا قبلاً اجرا شده است.'; }
                $payload=$action->payload??[];
                if (in_array($action->kind,['draft','issue','refer'],true)) {
                    $record=$this->creator->create($user,['company_id'=>$setting->company_id,'priority'=>'normal','confidential'=>true]+$payload,$action->kind==='issue');
                    if ($action->kind==='refer') {
                        $commission=SecretariatCommission::where('company_id',$setting->company_id)->where('is_active',true)->findOrFail((int)$payload['commission_id']);
                        $this->agenda->queue($user,$record,$commission);
                    }
                } else {
                    $new=in_array($action->kind,self::NEW_KINDS,true);
                    $record=$this->access->visible($user)->whereKey($action->directive_id)->where('company_id',$setting->company_id)
                        ->when(!$new,fn($q)=>$q->where('assigned_to',$user->id))->lockForUpdate()->firstOrFail();
                    if($new) abort_unless($this->allowNew(User::findOrFail($user->id),$current,$record,$action->kind),403);
                    if ((int)$record->events()->latest('id')->lockForUpdate()->value('id')!==(int)$action->event_version) { return 'دستور تغییر کرده است؛ درخواست جدید بسازید.'; }
                    $record=match($action->kind) {
                        'receive'=>$this->workflow->receive($user,$record),'start'=>$this->workflow->start($user,$record),
                        'progress'=>$this->workflow->report($user,$record,$payload['note'],$payload['progress']),
                        'block'=>$this->workflow->report($user,$record,$payload['note'],$payload['progress'],true),
                        'submit'=>$this->workflow->submit($user,$record,$payload['note']),
                        'approve','return'=>$this->workflow->review($user,$record,$action->kind==='approve',$payload['note']),
                        'extend'=>$this->workflow->requestExtension($user,$record,$payload['due_at'],$payload['note']),
                        'approveextension','rejectextension'=>$this->workflow->decideExtension($user,$record,$payload['request_id'],$action->kind==='approveextension',$payload['note']),
                        'reassign'=>$this->workflow->reassign($user,$record,$payload['target'],$payload['note']),
                        default=>throw new \RuntimeException('Unsupported action'),
                    };
                }
                $action->forceFill(['consumed_at'=>now(),'payload'=>null])->save();
                return 'ثبت شد. شناسه پیگیری: '.$record->public_id;
            });
        } catch (\Throwable) { return 'اقدام انجام نشد؛ وضعیت یا دسترسی را در پنل بررسی کنید.'; }
    }
}
