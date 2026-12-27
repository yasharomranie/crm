<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\SecretariatReportProposal as Proposal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** An invitation is not an active schedule, consent, or a grant of access. */
final class SecretariatReportProposals
{
    public function __construct(private readonly DirectiveAccess $access,private readonly SecretariatReportScheduler $scheduler) {}

    private function manager(User $actor,int $company): bool
    {
        return $this->access->canIssue($actor,$company) && $actor->can('management-secretariat-reports.access');
    }

    public function recipients(User $actor,int $company): array
    {
        if (! $this->manager($actor,$company)) { return []; }
        return SecretariatMembership::where('company_id',$company)->where('is_active',true)
            ->whereIn('role',[SecretariatRole::Chair->value,SecretariatRole::InternalManager->value])
            ->where('user_id','!=',$actor->id)->whereHas('user',fn($q)=>$q->where('is_active',true))
            ->with('user')->orderBy('user_id')->get()->filter(fn($row)=>$row->user->can('management-secretariat-reports.access'))
            ->mapWithKeys(fn($row)=>[$row->user_id=>$row->user->name])->all();
    }

    public function propose(User $actor,int $company,int $recipient,array $input): Proposal
    {
        abort_unless($this->manager($actor,$company),403);
        // A recipient can choose their own scoped filters and external channels later.
        $data=$this->scheduler->validateInput(array_intersect_key($input,array_flip([
            'name','focus','period','frequency','day_of_week','jalali_day','time',
        ]))+['is_active'=>false,'bale_enabled'=>false,'include_ai'=>false]);
        return DB::transaction(function () use ($actor,$company,$recipient,$data): Proposal {
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            abort_unless(array_key_exists($recipient,$this->recipients($actor,$company)),403);
            $pending=Proposal::where('proposer_id',$actor->id)->where('company_id',$company)->where('state','pending')->where('expires_at','>',now());
            if ((clone $pending)->count()>=10) {
                throw ValidationException::withMessages(['recipient'=>'حداکثر ۱۰ پیشنهاد باز مجاز است.']);
            }
            if ((clone $pending)->where('recipient_id',$recipient)->exists()) {
                throw ValidationException::withMessages(['recipient'=>'برای این گیرنده یک پیشنهاد در انتظار پاسخ وجود دارد.']);
            }
            return Proposal::forceCreate(['company_id'=>$company,'proposer_id'=>$actor->id,'recipient_id'=>$recipient,
                'payload'=>$data,'expires_at'=>now()->addDays(7),'state'=>'pending']);
        });
    }

    public function resolve(User $recipient,int $id,bool $accept): Proposal
    {
        return DB::transaction(function () use ($recipient,$id,$accept): Proposal {
            $initial=Proposal::where('recipient_id',$recipient->id)->findOrFail($id);
            Company::whereKey($initial->company_id)->lockForUpdate()->firstOrFail();
            $row=Proposal::where('recipient_id',$recipient->id)->lockForUpdate()->findOrFail($id);
            abort_unless($this->manager($recipient,(int)$row->company_id),403);
            abort_unless($row->state==='pending' && $row->expires_at->isFuture(),409);
            if ($accept) {
                abort_unless($row->proposer && $this->manager($row->proposer,(int)$row->company_id),403);
                $data=array_replace($row->payload,['is_active'=>true,'bale_enabled'=>false,'include_ai'=>false,'department_id'=>null,'assignee_id'=>null]);
                $schedule=$this->scheduler->save($recipient,(int)$row->company_id,$data);
                $row->forceFill(['schedule_id'=>$schedule->id,'state'=>'accepted','resolved_at'=>now()])->save();
            } else {
                $row->forceFill(['state'=>'declined','resolved_at'=>now()])->save();
            }
            return $row;
        });
    }
}
