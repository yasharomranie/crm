<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\DirectiveAccess;
use App\Domain\ManagementSecretariat\SecretariatReportScheduler;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\SecretariatMembership;
use App\Models\SecretariatReportSchedule;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

class ManagementSecretariatReports extends Page
{
    use HasAccessControlledPage { canAccess as private moduleAccess; }
    protected string $view='filament.pages.management-secretariat-reports';
    protected static string|BackedEnum|null $navigationIcon=Heroicon::OutlinedCalendarDays;
    protected static string|\UnitEnum|null $navigationGroup='دبیرخانه هوشمند مدیریت';
    protected static ?string $navigationLabel='گزارش‌های پیام‌رسان و دوره‌ای';
    protected static ?string $title='تنظیم گزارش‌های دوره‌ای دبیرخانه';
    protected static ?int $navigationSort=9;
    #[Locked] public ?int $editing=null;
    public ?int $company=null;
    public ?int $recipient=null;
    public array $form=['name'=>'','focus'=>'all','period'=>'all','frequency'=>'daily','day_of_week'=>6,'jalali_day'=>1,'time'=>'08:00','is_active'=>false,'bale_enabled'=>false,'include_ai'=>false,'department_id'=>null,'assignee_id'=>null];

    public static function accessControlPermission(): string { return 'management-secretariat-reports.access'; }
    public static function canAccess(): bool
    {
        $user=Auth::user();
        return (bool)($user?->is_active && static::moduleAccess() && SecretariatMembership::where('user_id',$user->id)->where('is_active',true)->exists());
    }
    #[Locked] public ?string $baleCode=null;
    #[Locked] public ?int $baleCompany=null;
    public function requestBaleCode(int $company): void
    {
        abort_unless(static::canAccess(),403);
        $this->baleCode=app(\App\Domain\ManagementSecretariat\SecretariatBaleBinding::class)->issue(Auth::user(),$company);
        $this->baleCompany=$company;
    }
    public function baleDetailsConsent(int $company,bool $enabled): void
    {
        abort_unless(static::canAccess(),403);
        app(\App\Domain\ManagementSecretariat\SecretariatBaleBinding::class)->detailsConsent(Auth::user(),$company,$enabled);
        Notification::make()->title($enabled?'رضایت نمایش جزئیات غیرمحرمانه ثبت شد':'رضایت نمایش جزئیات لغو شد')->success()->send();
    }

    public function baleReportsConsent(int $company,bool $enabled): void
    {
        abort_unless(static::canAccess(),403);
        app(\App\Domain\ManagementSecretariat\SecretariatBaleBinding::class)->reportsConsent(Auth::user(),$company,$enabled);
        Notification::make()->title($enabled?'دریافت گزارش در بله فعال شد':'دریافت گزارش در بله لغو شد')->success()->send();
    }
    public function confirmBale(int $company,bool $confirm): void
    {
        abort_unless(static::canAccess(),403);
        app(\App\Domain\ManagementSecretariat\SecretariatBaleBinding::class)->confirm(Auth::user(),$company,$confirm);
        $this->baleCode=null; $this->baleCompany=null;
        Notification::make()->title($confirm?'اتصال بازو تأیید شد':'اتصال بازو لغو شد')->success()->send();
    }

    public function smsConsent(int $company,bool $enabled): void
    {
        abort_unless(static::canAccess(),403);
        app(\App\Domain\ManagementSecretariat\SecretariatSms::class)->consent(Auth::user(),$company,$enabled);
        Notification::make()->title($enabled?'رضایت دریافت پیامک ثبت شد':'رضایت دریافت پیامک لغو شد')->success()->send();
    }
    public function updatedCompany(): void { $this->recipient=null; $this->form['department_id']=null;$this->form['assignee_id']=null; }
    public function clearForm(): void
    {
        abort_unless(static::canAccess(),403);
        $this->editing=null;
        $this->reset('form','company','recipient');
    }
    public function edit(int $id): void
    {
        abort_unless(static::canAccess(),403);
        $row=SecretariatReportSchedule::where('user_id',Auth::id())->findOrFail($id);
        abort_unless(app(DirectiveAccess::class)->membership(Auth::user(),(int)$row->company_id),403);
        $this->editing=$row->id;
        $this->company=$row->company_id;
        $this->form=array_intersect_key($row->toArray(),$this->form);
    }
    public function save(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company],['company'=>'required|integer'])->validate();
        app(SecretariatReportScheduler::class)->save(Auth::user(),$this->company,$this->form,$this->editing);
        $this->clearForm();
        Notification::make()->title('برنامه گزارش ثبت شد')->success()->send();
    }
    public function propose(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company,'recipient'=>$this->recipient],['company'=>'required|integer','recipient'=>'required|integer'])->validate();
        abort_if($this->editing!==null,422);
        app(\App\Domain\ManagementSecretariat\SecretariatReportProposals::class)->propose(Auth::user(),$this->company,$this->recipient,$this->form);
        $this->clearForm();
        Notification::make()->title('پیشنهاد در کارتابل گیرنده ثبت شد؛ هیچ پیامی ارسال نشد')->success()->send();
    }

    public function resolveProposal(int $id,bool $accept): void
    {
        abort_unless(static::canAccess(),403);
        app(\App\Domain\ManagementSecretariat\SecretariatReportProposals::class)->resolve(Auth::user(),$id,$accept);
        Notification::make()->title($accept?'برنامه داخلی شخصی فعال شد':'پیشنهاد رد شد')->success()->send();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(),403);
        $companies=SecretariatMembership::where('user_id',Auth::id())->where('is_active',true)->with('company')->get()->pluck('company.name','company_id');
        $schedules=SecretariatReportSchedule::where('user_id',Auth::id())->whereIn('company_id',$companies->keys())->with(['company','runs'=>fn($q)=>$q->with(['baleDelivery','analysis'])->latest('id')->limit(5)])->get();
        $preferences=\App\Models\SecretariatSmsPreference::where('user_id',Auth::id())->whereIn('company_id',$companies->keys())->get()->keyBy('company_id');
        $baleLinks=\App\Models\SecretariatBaleLink::where('user_id',Auth::id())->whereIn('company_id',$companies->keys())->get()->keyBy('company_id');
        $baleCompanies=\App\Models\SecretariatBaleSetting::where('is_enabled',true)->whereIn('company_id',$companies->keys())->pluck('company_id')->all();
        $baleDetailCompanies=\App\Models\SecretariatBaleSetting::where('is_enabled',true)->where('directive_details_enabled',true)->whereIn('company_id',$companies->keys())->pluck('company_id')->all();
        $choices=$this->company && app(DirectiveAccess::class)->membership(Auth::user(),$this->company)?app(\App\Domain\ManagementSecretariat\SecretariatAssistant::class)->choices(Auth::user(),$this->company):['department'=>[],'assignee'=>[]];
        $roles=SecretariatMembership::where('user_id',Auth::id())->where('is_active',true)->get()->mapWithKeys(fn($row)=>[$row->company_id=>$row->role->value])->all();
        $recipients=$this->company && !$this->editing ? app(\App\Domain\ManagementSecretariat\SecretariatReportProposals::class)->recipients(Auth::user(),$this->company):[];
        $managerCompanies=collect($roles)->filter(fn($role)=>in_array($role,['chair','internal_manager'],true))->keys();
        $proposals=\App\Models\SecretariatReportProposal::where('recipient_id',Auth::id())->whereIn('company_id',$managerCompanies)
            ->where('state','pending')->where('expires_at','>',now())->with(['company','proposer'])->latest('id')->get();
        $sentProposals=\App\Models\SecretariatReportProposal::where('proposer_id',Auth::id())->whereIn('company_id',$managerCompanies)
            ->with(['company','recipient'])->latest('id')->limit(10)->get();
        $scopeHashes=$schedules->mapWithKeys(fn($schedule)=>[$schedule->id=>app(SecretariatReportScheduler::class)->scopeHash($schedule,Auth::user())])->all();
        return compact('scopeHashes','recipients','proposals','sentProposals','companies','schedules','preferences','baleLinks','baleCompanies','baleDetailCompanies','choices','roles')+['focuses'=>SecretariatReportScheduler::QUESTIONS];
    }
}
