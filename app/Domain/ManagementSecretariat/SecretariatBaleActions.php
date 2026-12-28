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
            $directive=$this->access->visible($user)->where('company_id',$setting->company_id)->where('public_id',$uuid)->where('assigned_to',$user->id)->first();
            if (! $directive) { return null; }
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
        };
        if (isset($payload['title'])) { $label.="؛ عنوان: ".$payload['title']; }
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
                    $record=$this->access->visible($user)->whereKey($action->directive_id)->where('company_id',$setting->company_id)->where('assigned_to',$user->id)->lockForUpdate()->firstOrFail();
                    if ((int)$record->events()->max('id')!==(int)$action->event_version) { return 'دستور تغییر کرده است؛ درخواست جدید بسازید.'; }
                    $record=match($action->kind) {
                        'receive'=>$this->workflow->receive($user,$record),'start'=>$this->workflow->start($user,$record),
                        'progress'=>$this->workflow->report($user,$record,$payload['note'],$payload['progress']),
                        'block'=>$this->workflow->report($user,$record,$payload['note'],$payload['progress'],true),
                        'submit'=>$this->workflow->submit($user,$record,$payload['note']),
                        default=>throw new \RuntimeException('Unsupported action'),
                    };
                }
                $action->forceFill(['consumed_at'=>now(),'payload'=>null])->save();
                return 'ثبت شد. شناسه پیگیری: '.$record->public_id;
            });
        } catch (\Throwable) { return 'اقدام انجام نشد؛ وضعیت یا دسترسی را در پنل بررسی کنید.'; }
    }
}
