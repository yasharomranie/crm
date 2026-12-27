<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\ManagementDirective;
use App\Models\SecretariatBaleAction as Action;
use App\Models\SecretariatBaleSetting as Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SecretariatBaleActions
{
    public function __construct(private readonly DirectiveAccess $access,private readonly DirectiveWorkflow $workflow,private readonly DirectiveCreator $creator) {}

    /** An unambiguous exact UUID and same active organization are required. No AI writes. */
    public function propose(User $user,Setting $setting,string $command): ?string
    {
        abort_unless($setting->is_enabled && $this->access->membership($user,(int)$setting->company_id),403);
        $directive=null;$payload=[];$kind=null;
        if (preg_match('/^\/(receive|start) ([a-f0-9-]{36})$/D',$command,$match)) {
            [$unused,$kind,$uuid]=$match;
        } elseif (preg_match('/^\/progress ([a-f0-9-]{36}) (\d{1,2}) (.{1,350})$/usD',$command,$match)) {
            $kind='progress';$uuid=$match[1];$payload=['progress'=>(int)$match[2],'note'=>$match[3]];
        } elseif (preg_match('/^\/draft ([^|]{1,100})\|([^|]{1,180})\|([^|]{1,180})$/uD',$command,$match)) {
            abort_unless($this->access->canIssue($user,(int)$setting->company_id),403);
            $kind='draft';$payload=['title'=>trim($match[1]),'description'=>trim($match[2]),'expected_result'=>trim($match[3])];
            if (in_array('',$payload,true)) { return null; }
        } else { return null; }
        if ($kind!=='draft') {
            if (! Str::isUuid($uuid)) { return null; }
            $directive=$this->access->visible($user)->where('company_id',$setting->company_id)->where('public_id',$uuid)->where('assigned_to',$user->id)->first();
            if (! $directive) { return null; }
        }
        $code=bin2hex(random_bytes(12));
        Action::forceCreate(['company_id'=>$setting->company_id,'user_id'=>$user->id,'directive_id'=>$directive?->id,
            'bot_fingerprint'=>$setting->token_fingerprint,'code_hash'=>hash('sha256',$code),'kind'=>$kind,'payload'=>$payload,
            'event_version'=>$directive?(int)$directive->events()->max('id'):null,'expires_at'=>now()->addMinutes(5)]);
        $label=match($kind){'receive'=>'اعلام دریافت','start'=>'شروع اجرا','progress'=>'ثبت پیشرفت '.$payload['progress'].'٪','draft'=>'ایجاد پیش‌نویس محرمانه (نه صدور و نه ارجاع)'};
        return "درخواست {$label} دریافت شد. اگر همین اقدام را تأیید می‌کنید، تا پنج دقیقه پیام زیر را ارسال کنید:\n/confirm {$code}\nدر غیر این صورت هیچ اقدامی انجام نمی‌شود.";
    }

    /** Confirmation, revalidation, change and audit commit together. */
    public function confirm(User $user,Setting $setting,string $code): string
    {
        if (! preg_match('/^[a-f0-9]{24}$/D',$code)) { return 'درخواست معتبر نیست.'; }
        try {
            return DB::transaction(function () use ($user,$setting,$code): string {
                $current=Setting::whereKey($setting->id)->lockForUpdate()->firstOrFail();
                abort_unless($current->is_enabled && $current->token_fingerprint===$setting->token_fingerprint && $this->access->membership($user,(int)$setting->company_id),403);
                $action=Action::where('company_id',$setting->company_id)->where('user_id',$user->id)->where('bot_fingerprint',$setting->token_fingerprint)
                    ->where('code_hash',hash('sha256',$code))->whereNull('consumed_at')->lockForUpdate()->first();
                if (! $action || $action->expires_at->isPast()) { return 'درخواست منقضی یا قبلاً اجرا شده است.'; }
                $payload=$action->payload??[];
                if ($action->kind==='draft') {
                    $record=$this->creator->create($user,['company_id'=>$setting->company_id,'priority'=>'normal','confidential'=>true]+$payload,false);
                } else {
                    $record=$this->access->visible($user)->whereKey($action->directive_id)->where('company_id',$setting->company_id)->where('assigned_to',$user->id)->lockForUpdate()->firstOrFail();
                    if ((int)$record->events()->max('id')!==(int)$action->event_version) { return 'دستور تغییر کرده است؛ درخواست جدید بسازید.'; }
                    $record=match($action->kind) {
                        'receive'=>$this->workflow->receive($user,$record),'start'=>$this->workflow->start($user,$record),
                        'progress'=>$this->workflow->report($user,$record,$payload['note'],$payload['progress']),
                        default=>throw new \RuntimeException('Unsupported action'),
                    };
                }
                $action->forceFill(['consumed_at'=>now(),'payload'=>null])->save();
                return 'ثبت شد. شناسه پیگیری: '.$record->public_id;
            });
        } catch (\Throwable) { return 'اقدام انجام نشد؛ وضعیت یا دسترسی را در پنل بررسی کنید.'; }
    }
}
