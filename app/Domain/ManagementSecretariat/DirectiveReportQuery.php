<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\Jalalian;

final class DirectiveReportQuery
{
    public function __construct(private readonly DirectiveAccess $access) {}

    /** Date filter is the registration date of the directive; all metrics use this cohort. */
    public function base(User $user,array $filters=[]): Builder
    {
        $data=Validator::make($filters,[
            'company'=>['nullable','integer','min:1'],'department'=>['nullable','integer','min:1'],
            'assignee'=>['nullable','integer','min:1'],
            'issuer_role'=>['nullable',Rule::in(['chair','internal_manager'])],
            'priority'=>['nullable',Rule::in(['normal','important','urgent','critical'])],
            'period'=>['nullable',Rule::in(['all','today','week','month','custom'])],
            'from'=>['nullable','string','max:10'],'to'=>['nullable','string','max:10'],
            'search'=>['nullable','string','max:150'],
            'state'=>['nullable',Rule::in(array_merge(['all','open','overdue','critical','review_mine'],array_map(fn($s)=>$s->value,Status::cases())))],
        ])->validate();

        $query=$this->access->visible($user);
        foreach (['company'=>'company_id','department'=>'department_id','assignee'=>'assigned_to','issuer_role'=>'issuer_role','priority'=>'priority'] as $filter=>$column) {
            if (isset($data[$filter]) && $data[$filter] !== '') { $query->where($column,$data[$filter]); }
        }
        if (! empty($data['search'])) {
            $like='%'.trim($data['search']).'%';
            $query->where(fn(Builder $q)=>$q->where('title','like',$like)->orWhere('public_id',$data['search']));
        }
        $now=now()->timezone('Asia/Tehran');
        $period=$data['period'] ?? 'all';
        if ($period==='today') { $query->whereBetween('created_at',[$now->copy()->startOfDay(),$now->copy()->endOfDay()]); }
        elseif ($period==='week') { $query->whereBetween('created_at',[$now->copy()->startOfWeek(Carbon::SATURDAY),$now->copy()->endOfDay()]); }
        elseif ($period==='month') {
            $start=Carbon::instance(Jalalian::fromFormat('Y/m/d',Jalalian::fromCarbon($now)->format('Y/m').'/01')->toCarbon())->startOfDay();
            $query->whereBetween('created_at',[$start,$now->copy()->endOfDay()]);
        } elseif ($period==='custom') {
            $from=$this->jalali($data['from'] ?? null,'from')->startOfDay();
            $to=$this->jalali($data['to'] ?? null,'to')->endOfDay();
            if ($from->gt($to)) { throw ValidationException::withMessages(['from'=>'بازه تاریخ نامعتبر است.']); }
            $query->whereBetween('created_at',[$from,$to]);
        }
        return $query;
    }

    /** Render list slice separately; KPI totals continue to reflect the selected cohort. */
    public function list(User $user,array $filters=[]): Builder
    {
        $query=$this->base($user,$filters);
        return match($filters['state'] ?? 'all') {
            'all',null,'' => $query,
            'open' => $this->open($query),
            'overdue' => $this->open($query)->whereNotNull('due_at')->where('due_at','<',now()),
            'critical' => $this->open($query)->where('priority','critical'),
            'review_mine' => $query->where('issued_by',$user->id)->where('status',Status::AwaitingReview->value),
            default => $query->where('status',$filters['state']),
        };
    }

    public function open(Builder $query): Builder
    {
        return $query->whereNotIn('status',[Status::Draft->value,Status::Closed->value,Status::Cancelled->value]);
    }

    private function jalali(?string $value,string $field): Carbon
    {
        $input=strtr((string)$value,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        try {
            if (! preg_match('/^\d{4}\/\d{2}\/\d{2}$/D',$input)) { throw new \RuntimeException; }
            $parsed=Jalalian::fromFormat('Y/m/d',$input);
            $carbon=$parsed->toCarbon();
            if (Jalalian::fromCarbon($carbon)->format('Y/m/d') !== $input) { throw new \RuntimeException; }
            return Carbon::instance($carbon);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field=>'تاریخ شمسی معتبر را با قالب ۱۴۰۵/۱۰/۰۶ وارد کنید.']);
        }
    }
}
