<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\FormTemplate;
use App\Models\ManagementDirective;
use App\Models\SecretariatCommission;
use App\Models\SecretariatMembership;
use App\Models\SecretariatNotificationSetting;
use Illuminate\Support\Facades\Validator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Administrative provisioning only, not a way to acquire authority over directives. */
final class SecretariatSetup
{
    /** Setup is a separate, privileged CRM permission. The legacy role-less Gate fallback is not sufficient. */
    public static function canConfigure(?User $actor): bool
    {
        return $actor !== null && $actor->is_active
            && $actor->can('management-secretariat-setup.access')
            && ($actor->isDeveloper() || $actor->hasRole('admin')
                || $actor->checkPermissionTo('management-secretariat-setup.access'));
    }

    private function authorize(User $actor): void
    {
        abort_unless(self::canConfigure($actor), 403);
    }

    private function log(User $actor, int $company, string $action, array $metadata): void
    {
        DB::table('secretariat_configuration_events')->insert([
            'actor_id'=>$actor->id,'company_id'=>$company,'action'=>$action,
            'metadata'=>json_encode($metadata,JSON_THROW_ON_ERROR),'occurred_at'=>now(),
        ]);
    }

    public function setMembership(User $actor, int $company, int $target, SecretariatRole $role, bool $enabled): void
    {
        $this->authorize($actor);
        abort_if((int)$actor->id === $target, 403, 'Cannot grant management authority to oneself.');
        DB::transaction(function () use ($actor,$company,$target,$role,$enabled): void {
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            User::whereKey($target)->where('is_active',true)->firstOrFail();
            $member = SecretariatMembership::where('company_id',$company)->where('user_id',$target)->lockForUpdate()->first();
            if ($member && ($member->role !== $role || ! $enabled)
                && ManagementDirective::where('company_id',$company)->where('issued_by',$target)
                    ->whereNotIn('status',[Status::Closed->value,Status::Cancelled->value])->exists()) {
                throw ValidationException::withMessages(['role'=>'ابتدا تکلیف دستورهای باز صادرشده توسط این مدیر را مشخص کنید.']);
            }
            $before = $member ? ['role'=>$member->role->value,'is_active'=>$member->is_active] : null;
            if ($member) { $member->forceFill(['role'=>$role,'is_active'=>$enabled])->save(); }
            else { SecretariatMembership::forceCreate(['company_id'=>$company,'user_id'=>$target,'role'=>$role,'is_active'=>$enabled]); }
            $this->log($actor,$company,'membership_changed',['user_id'=>$target,'before'=>$before,'role'=>$role->value,'active'=>$enabled]);
        });
    }

    /** Existing staff in the chosen company, with an explicit dashboard grant.
     * Deliberately exclude privileged technical accounts and every existing membership,
     * including disabled memberships: bulk enrollment must never change or restore a role.
     */
    public function executorCandidates(User $actor, int $company, bool $includeUnassigned = false): \Illuminate\Support\Collection
    {
        $this->authorize($actor);
        return User::query()->where('is_active',true)->where('id','!=',$actor->id)
            ->where(function ($query) use ($company, $includeUnassigned): void {
                $query->whereHas('department',fn($q)=>$q->where('company_id',$company));
                if ($includeUnassigned) {
                    $query->orWhere(fn($q)=>$q->whereNull('department_id')->whereNotIn('id',
                        SecretariatMembership::where('company_id','!=',$company)->select('user_id')));
                }
            })
            ->whereNotIn('id',SecretariatMembership::where('company_id',$company)->select('user_id'))
            ->with(['department','roles.permissions','permissions'])->orderBy('name')->get()
            ->filter(fn(User $user)=>$this->isEligibleExecutor($user,$actor,$company,$includeUnassigned))
            ->take(200)->values();
    }

    private function isEligibleExecutor(User $user, User $actor, int $company, bool $includeUnassigned = false): bool
    {
        return $user->is_active && (int)$user->id !== (int)$actor->id
            && ((int)$user->department?->company_id === $company
                || ($includeUnassigned && $user->department_id === null
                    && ! SecretariatMembership::where('user_id',$user->id)->where('company_id','!=',$company)->exists()))
            && ! $user->hasRole('admin') && ! $user->isDeveloper()
            && $user->checkPermissionTo('management-secretariat-dashboard.access')
            && $user->can('management-secretariat-dashboard.access');
    }

    /** Atomic, idempotent for repeated submissions; never overwrites existing roles. */
    public function enrollExecutors(User $actor, int $company, array $targets, bool $includeUnassigned = false): int
    {
        $this->authorize($actor);
        $data=Validator::make(['targets'=>$targets],[
            'targets'=>'required|array|min:1|max:200','targets.*'=>'required|integer|min:1|distinct',
        ])->validate();
        $ids=array_map('intval',$data['targets']);
        abort_if(in_array((int)$actor->id,$ids,true),403);
        return DB::transaction(function () use ($actor,$company,$ids,$includeUnassigned): int {
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            $users=User::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->with(['department','roles.permissions','permissions'])->get();
            if($users->count()!==count($ids)) {
                throw ValidationException::withMessages(['executorTargets'=>'فهرست کارکنان تغییر کرده است. دوباره انتخاب کنید.']);
            }
            $existing=SecretariatMembership::where('company_id',$company)->whereIn('user_id',$ids)->lockForUpdate()->pluck('user_id')->map(fn($id)=>(int)$id)->all();
            $count=0;
            foreach($users as $user) {
                if(in_array((int)$user->id,$existing,true)) { continue; }
                if(! $this->isEligibleExecutor($user,$actor,$company,$includeUnassigned)) {
                    throw ValidationException::withMessages(['executorTargets'=>'حداقل یک کاربر فعال، متعلق به سازمان یا دارای مجوز لازم نیست. هیچ عضویتی ثبت نشد.']);
                }
                SecretariatMembership::forceCreate(['company_id'=>$company,'user_id'=>$user->id,'role'=>SecretariatRole::Executor,'is_active'=>true]);
                $this->log($actor,$company,'membership_changed',['user_id'=>$user->id,'before'=>null,'role'=>SecretariatRole::Executor->value,'active'=>true,'bulk'=>true,'unassigned_confirmed'=>$user->department_id === null && $includeUnassigned]);
                ++$count;
            }
            return $count;
        });
    }

    public function mapCommission(User $actor, int $company, int $templateId, string $name): SecretariatCommission
    {
        $this->authorize($actor);
        if (trim($name)==='' || mb_strlen($name)>191) {
            throw ValidationException::withMessages(['name'=>'نام معتبر کمیسیون را وارد کنید.']);
        }
        return DB::transaction(function () use ($actor,$company,$templateId,$name): SecretariatCommission {
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            $template = FormTemplate::with('department')->whereKey($templateId)->where('is_active',true)->firstOrFail();
            if ($template->department_id && (int)$template->department?->company_id !== $company) {
                throw ValidationException::withMessages(['template_id'=>'فرم متعلق به سازمان انتخاب‌شده نیست.']);
            }
            $mapping = SecretariatCommission::where('form_template_id',$templateId)->first();
            if ($mapping) {
                abort_unless((int)$mapping->company_id === $company,409);
                $mapping->forceFill(['name'=>$name,'is_active'=>true])->save();
            } else {
                $mapping = SecretariatCommission::forceCreate(['company_id'=>$company,'form_template_id'=>$templateId,'name'=>$name,'is_active'=>true]);
            }
            $this->log($actor,$company,'commission_mapped',['commission_id'=>$mapping->id,'form_template_id'=>$templateId]);
            return $mapping;
        });
    }

    public function configureReminders(User $actor,int $company,array $input): void
    {
        $this->authorize($actor);
        $data=Validator::make($input,[
            'is_enabled'=>'required|boolean','database_enabled'=>'required|boolean','push_enabled'=>'required|boolean','sms_enabled'=>'sometimes|boolean','sms_daily_cap'=>'sometimes|integer|min:1|max:10',
            'quiet_starts_at'=>'required|date_format:H:i|different:quiet_ends_at','quiet_ends_at'=>'required|date_format:H:i',
            'escalation_hours'=>'required|integer|min:1|max:168','working_days'=>'required|array|min:1|max:7',
            'working_days.*'=>'integer|min:0|max:6|distinct',
        ])->validate();

        DB::transaction(function () use ($actor,$company,$data): void {
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            $setting=SecretariatNotificationSetting::where('company_id',$company)->lockForUpdate()->first();
            $data['working_days']=array_values(array_map('intval',$data['working_days']));
            if ($setting) { $setting->forceFill($data)->save(); }
            else { SecretariatNotificationSetting::forceCreate(['company_id'=>$company]+$data); }
            $this->log($actor,$company,'reminders_configured',$data);
        });
    }

    public function configureAi(User $actor,int $company,array $input): void
    {
        $this->authorize($actor);
        $data=Validator::make($input,['is_enabled'=>'required|boolean','daily_limit'=>'required|integer|min:1|max:50'])->validate();
        DB::transaction(function () use ($actor,$company,$data): void {
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            $setting=\App\Models\SecretariatAiSetting::where('company_id',$company)->lockForUpdate()->first();
            if ($setting) { $setting->forceFill($data)->save(); }
            else { \App\Models\SecretariatAiSetting::forceCreate(['company_id'=>$company]+$data); }
            $this->log($actor,$company,'ai_configured',$data);
        });
    }

    public function setSecretary(User $actor,int $commissionId,int $target,bool $enabled): void
    {
        $this->authorize($actor);
        abort_if((int)$actor->id === $target,403);
        DB::transaction(function () use ($actor,$commissionId,$target,$enabled): void {
            $commission=SecretariatCommission::whereKey($commissionId)->lockForUpdate()->firstOrFail();
            abort_unless(SecretariatMembership::where('company_id',$commission->company_id)->where('user_id',$target)
                ->where('role',SecretariatRole::CommissionSecretary->value)->where('is_active',true)->whereHas('user',fn($q)=>$q->where('is_active',true))->exists(),422);
            $enabled ? $commission->secretaries()->syncWithoutDetaching([$target]) : $commission->secretaries()->detach($target);
            $this->log($actor,(int)$commission->company_id,'secretary_changed',['commission_id'=>$commissionId,'user_id'=>$target,'active'=>$enabled]);
        });
    }
}
