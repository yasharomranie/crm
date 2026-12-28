<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\SecretariatNotificationOutbox as Outbox;
use App\Models\SecretariatNotificationSetting as Setting;
use App\Models\SecretariatSmsPreference as Preference;
use App\Models\User;
use App\Support\SmsGateway;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class SecretariatSms
{
    public function __construct(private readonly DirectiveAccess $access) {}

    private function number(User $user): ?string
    {
        $raw=preg_replace('/[\s\-]/','',strtr((string)$user->mobile,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']));
        if (str_starts_with($raw,'+98')) { $raw='0'.substr($raw,3); }
        elseif (str_starts_with($raw,'0098')) { $raw='0'.substr($raw,4); }
        return preg_match('/^09\d{9}$/D',$raw)?$raw:null;
    }

    private function hash(string $phone): string { return hash_hmac('sha256',$phone,(string)config('app.key')); }

    public function verify(User $actor,int $company,User $target,bool $verified): void
    {
        abort_unless($actor->is_active && $actor->isDeveloper() && $actor->can('management-secretariat-setup.access') && $actor->id!==$target->id && $this->access->membership($target,$company),403);
        $number=$this->number($target);
        if ($verified && ! $number) { throw ValidationException::withMessages(['target'=>'شماره همراه معتبر در پرونده کاربر ثبت نشده است.']); }
        DB::transaction(function () use ($actor,$company,$target,$verified,$number): void {
            User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $pref=Preference::unguarded(fn()=>Preference::firstOrCreate(['company_id'=>$company,'user_id'=>$target->id]));
            $pref->forceFill(['verified_phone_hash'=>$verified?$this->hash($number):null,'verified_by'=>$actor->id,
                'verified_at'=>$verified?now():null,'consented_at'=>null])->save();
            DB::table('secretariat_configuration_events')->insert(['actor_id'=>$actor->id,'company_id'=>$company,'action'=>'sms_phone_verified','metadata'=>json_encode(['user_id'=>$target->id,'verified'=>$verified],JSON_THROW_ON_ERROR),'occurred_at'=>now()]);
        });
    }

    public function consent(User $user,int $company,bool $enabled): void
    {
        abort_unless($this->access->membership($user,$company),403);
        DB::transaction(function () use ($user,$company,$enabled): void {
            $current=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $pref=Preference::where('company_id',$company)->where('user_id',$user->id)->lockForUpdate()->first();
            if ($enabled && ! $this->verified($current,$pref)) { throw ValidationException::withMessages(['sms'=>'ابتدا مالکیت شماره همراه باید تأیید شود.']); }
            if ($pref) { $pref->forceFill(['consented_at'=>$enabled?now():null])->save(); }
        });
    }

    private function verified(User $user,?Preference $pref): bool
    {
        $number=$this->number($user);
        return (bool)($number && $pref?->verified_at && $pref->verified_phone_hash && hash_equals($pref->verified_phone_hash,$this->hash($number)));
    }

    public function eligible(Setting $setting,User $user): bool
    {
        if (! $setting->sms_enabled || ! Schema::hasTable('secretariat_sms_preferences')) { return false; }
        $pref=Preference::where('company_id',$setting->company_id)->where('user_id',$user->id)->first();
        return $this->verified($user,$pref) && $pref->consented_at!==null;
    }

    /** Called under outbox transaction. Serialize caps per recipient and organization. */
    public function claimAllowed(Setting $setting,User $user,Carbon $now): bool
    {
        $pref=Preference::where('company_id',$setting->company_id)->where('user_id',$user->id)->lockForUpdate()->first();
        if (! $setting->sms_enabled || ! $this->verified($user,$pref) || ! $pref->consented_at) { return false; }
        return Outbox::where('recipient_id',$user->id)->where('channel','sms')->whereIn('state',['sending','accepted','uncertain'])
            ->where('claimed_at','>=',$now->copy()->startOfDay())
            ->whereHas('directive',fn($q)=>$q->where('company_id',$setting->company_id))->count()<max(1,(int)$setting->sms_daily_cap);
    }

    public function send(Outbox $row): string
    {
        $user=$row->recipient()->first();
        $directive=$row->directive()->first();
        $setting=$directive?Setting::where('company_id',$directive->company_id)->first():null;
        if (! $user || ! $directive || ! $setting?->is_enabled || ! $this->eligible($setting,$user)
            || ! $this->access->canView($user,$directive) || ! $user->can('management-secretariat-dashboard.access')) { return 'skipped'; }
        return SmsGateway::sendChecked($this->number($user),'یادآوری دبیرخانه مدیریت: کارتابل خود را بررسی کنید.');
    }
}
