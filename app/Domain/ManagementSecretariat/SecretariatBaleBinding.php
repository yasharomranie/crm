<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\Company;
use App\Models\SecretariatBaleLink as Link;
use App\Models\SecretariatBaleSetting as Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SecretariatBaleBinding
{
    public function __construct(private readonly DirectiveAccess $access) {}

    /** A dedicated bot token, never reused across organizations; rotation revokes all old pairings. */
    public function configure(User $actor,int $company,?string $token,bool $enabled,?bool $directory=null,?bool $details=null): void
    {
        abort_unless($actor->is_active && $actor->isDeveloper() && $actor->can('management-secretariat-setup.access'),403);
        if ($token!==null && ! preg_match('/^\d{1,20}:[A-Za-z0-9_-]{10,150}$/D',$token)) {
            throw ValidationException::withMessages(['baleToken'=>'قالب توکن بازو نامعتبر است.']);
        }
        DB::transaction(function () use ($actor,$company,$token,$enabled,$directory,$details): void {
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            $setting=Setting::where('company_id',$company)->lockForUpdate()->first()??Setting::forceCreate(['company_id'=>$company]);
            $fingerprint=$token!==null?hash_hmac('sha256',$token,(string)config('app.key')):$setting->token_fingerprint;
            if ($fingerprint && Setting::where('token_fingerprint',$fingerprint)->where('company_id','!=',$company)->exists()) {
                throw ValidationException::withMessages(['baleToken'=>'برای هر سازمان یک بازوی اختصاصی و مستقل تعریف کنید.']);
            }
            if ($token!==null && $fingerprint!==$setting->token_fingerprint) {
                Link::where('company_id',$company)->update(['code_hash'=>null,'expires_at'=>null,'chat_id'=>null,'bale_user_id'=>null,'confirmed_at'=>null,'reports_enabled'=>false,'details_consent'=>false]);
                $setting->forceFill(['token'=>$token,'token_fingerprint'=>$fingerprint,'next_offset'=>0,'last_result'=>null,'last_checked_at'=>null]);
            }
            if ($enabled && ! $fingerprint) { throw ValidationException::withMessages(['baleToken'=>'ابتدا توکن اختصاصی بازو را ثبت کنید.']); }
            $setting->forceFill(['is_enabled'=>$enabled]);
            if ($directory!==null) $setting->forceFill(['directory_enabled'=>$directory]);
            if ($details!==null) $setting->forceFill(['directive_details_enabled'=>$details]);
            $setting->save();
            DB::table('secretariat_configuration_events')->insert(['actor_id'=>$actor->id,'company_id'=>$company,'action'=>'bale_configured','metadata'=>json_encode(['enabled'=>$enabled,'token_changed'=>$token!==null,'directory'=>$setting->directory_enabled,'details'=>$setting->directive_details_enabled],JSON_THROW_ON_ERROR),'occurred_at'=>now()]);
        });
    }

    public function issue(User $user,int $company): string
    {
        abort_unless($this->access->membership($user,$company) && $user->can('management-secretariat-reports.access'),403);
        return DB::transaction(function () use ($user,$company): string {
            $setting=Setting::where('company_id',$company)->lockForUpdate()->first();
            abort_unless($setting?->is_enabled && $setting->token_fingerprint,422);
            $code=bin2hex(random_bytes(16));
            $link=Link::unguarded(fn()=>Link::firstOrCreate(['company_id'=>$company,'user_id'=>$user->id]));
            $link->forceFill(['code_hash'=>hash('sha256',$code),'expires_at'=>now()->addMinutes(10),'chat_id'=>null,'bale_user_id'=>null,'confirmed_at'=>null,'reports_enabled'=>false,'details_consent'=>false])->save();
            return $code;
        });
    }

    public function pair(Setting $setting,string $code,string $chat,string $sender): bool
    {
        if (! preg_match('/^[a-f0-9]{32}$/D',$code) || ! preg_match('/^\d{1,20}$/D',$chat) || ! preg_match('/^\d{1,20}$/D',$sender)) { return false; }
        return DB::transaction(function () use ($setting,$code,$chat,$sender): bool {
            $current=Setting::whereKey($setting->id)->lockForUpdate()->firstOrFail();
            if (! $current->is_enabled || $current->token_fingerprint!==$setting->token_fingerprint) { return false; }
            $link=Link::where('company_id',$setting->company_id)->where('code_hash',hash('sha256',$code))->lockForUpdate()->first();
            if (! $link?->expires_at || $link->expires_at->isPast() || ! $link->user || ! $this->access->membership($link->user,(int)$setting->company_id)) { return false; }
            if (Link::where('company_id',$setting->company_id)->where('id','!=',$link->id)->where(fn($q)=>$q->where('chat_id',$chat)->orWhere('bale_user_id',$sender))->exists()) { return false; }
            $link->forceFill(['code_hash'=>null,'chat_id'=>$chat,'bale_user_id'=>$sender,'expires_at'=>now()->addMinutes(10),'confirmed_at'=>null])->save();
            return true;
        });
    }

    public function confirm(User $user,int $company,bool $confirm): void
    {
        abort_unless($this->access->membership($user,$company),403);
        DB::transaction(function () use ($user,$company,$confirm): void {
            $link=Link::where('company_id',$company)->where('user_id',$user->id)->lockForUpdate()->firstOrFail();
            if ($confirm) {
                abort_unless($link->chat_id && $link->bale_user_id && $link->expires_at?->isFuture(),422);
                $link->forceFill(['confirmed_at'=>now(),'expires_at'=>null])->save();
            } else {
                $link->forceFill(['confirmed_at'=>null,'code_hash'=>null,'expires_at'=>null,'chat_id'=>null,'bale_user_id'=>null,'reports_enabled'=>false,'details_consent'=>false])->save();
            }
        });
    }

    public function reportsConsent(User $user,int $company,bool $enabled): void
    {
        abort_unless($this->access->membership($user,$company) && $user->can('management-secretariat-reports.access'),403);
        DB::transaction(function () use ($user,$company,$enabled): void {
            $setting=Setting::where('company_id',$company)->lockForUpdate()->first();
            $link=Link::where('company_id',$company)->where('user_id',$user->id)->lockForUpdate()->firstOrFail();
            abort_if($enabled && (! $setting?->is_enabled || ! $link->confirmed_at || ! $link->chat_id),422);
            $link->forceFill(['reports_enabled'=>$enabled])->save();
        });
    }

    public function detailsConsent(User $user,int $company,bool $enabled): void
    {
        abort_unless($this->access->membership($user,$company) && $user->can('management-secretariat-reports.access'),403);
        DB::transaction(function () use ($user,$company,$enabled): void {
            $setting=Setting::where('company_id',$company)->lockForUpdate()->first();
            $link=Link::where('company_id',$company)->where('user_id',$user->id)->lockForUpdate()->firstOrFail();
            abort_if($enabled && (! $setting?->is_enabled || ! $setting->directive_details_enabled || ! $link->confirmed_at),422);
            $link->forceFill(['details_consent'=>$enabled])->save();
        });
    }

    public function recipient(Setting $setting,string $chat,string $sender): ?User
    {
        if (! $setting->is_enabled) { return null; }
        $link=Link::where('company_id',$setting->company_id)->where('chat_id',$chat)->where('bale_user_id',$sender)->whereNotNull('confirmed_at')->first();
        return $link?->user && $link->user->can('management-secretariat-reports.access') && $this->access->membership($link->user,(int)$setting->company_id)?$link->user:null;
    }
}
