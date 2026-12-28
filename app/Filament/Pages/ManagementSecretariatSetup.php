<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\SecretariatSetup;
use App\Enums\SecretariatRole;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\Company;
use App\Models\FormTemplate;
use App\Models\SecretariatCommission;
use App\Models\SecretariatMembership;
use App\Models\SecretariatNotificationSetting;
use App\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class ManagementSecretariatSetup extends Page
{
    use HasAccessControlledPage { canAccess as private moduleAccess; }

    protected string $view = 'filament.pages.management-secretariat-setup';
    protected static string|BackedEnum|null $navigationIcon=Heroicon::OutlinedCog6Tooth;
    protected static string|\UnitEnum|null $navigationGroup='دبیرخانه هوشمند مدیریت';
    protected static ?string $navigationLabel='تنظیمات راه‌اندازی';
    protected static ?string $title='تنظیمات راه‌اندازی دبیرخانه';
    protected static ?int $navigationSort=99;

    public ?int $company = null;
    public ?int $target = null;
    public array $executorTargets = [];
    public bool $includeUnassigned = false;
    public string $role='executor';
    public bool $enabled=true;
    public ?int $templateId=null;
    public string $commissionName='';
    public ?int $commissionId=null;
    public array $reminders=['is_enabled'=>false,'database_enabled'=>true,'push_enabled'=>false,'sms_enabled'=>false,'sms_daily_cap'=>3,'quiet_starts_at'=>'18:00','quiet_ends_at'=>'08:00','escalation_hours'=>24,'working_days'=>[0,1,2,3,4,6]];

    public array $ai=['is_enabled'=>false,'daily_limit'=>12];

    public bool $baleEnabled=false;
    public bool $baleDirectory=false;
    public bool $baleDetails=false;
    public string $baleToken='';
    public function saveBale(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company],['company'=>'required|integer'])->validate();
        try {
            app(\App\Domain\ManagementSecretariat\SecretariatBaleBinding::class)->configure(Auth::user(),$this->company,$this->baleToken===''?null:$this->baleToken,$this->baleEnabled,$this->baleDirectory,$this->baleDetails);
        } finally { $this->baleToken=''; }
        Notification::make()->title('تنظیم بازوی اختصاصی ثبت شد')->success()->send();
    }

    public function testBaleConnection(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company],['company'=>'required|integer'])->validate();
        $result=app(\App\Domain\ManagementSecretariat\BaleApi::class)->diagnose(Auth::user(),$this->company);
        $message=match($result) {
            'ok'=>'اتصال و نبود وب‌هوک فعال تأیید شد؛ پیامی ارسال نشد.',
            'webhook'=>'بازو پاسخ می‌دهد اما وب‌هوک دارد؛ قبل از فعال‌سازی، تداخل سرویس را بررسی کنید.',
            'webhook_unknown'=>'بازو پاسخ می‌دهد اما وضعیت وب‌هوک قابل تأیید نیست.',
            'missing'=>'ابتدا توکن اختصاصی را ذخیره کنید.',
            'limited'=>'برای آزمون دوباره یک دقیقه صبر کنید.',
            default=>'اتصال تأیید نشد؛ توکن و دسترسی شبکه بررسی شود.',
        };
        $notice=Notification::make()->title($message);
        ($result==='ok'?$notice->success():$notice->warning())->send();
    }

    public bool $verifiedPhone=false;
    public function verifyPhone(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company,'target'=>$this->target],['company'=>'required|integer','target'=>'required|integer'])->validate();
        app(\App\Domain\ManagementSecretariat\SecretariatSms::class)->verify(Auth::user(),$this->company,User::findOrFail($this->target),$this->verifiedPhone);
        Notification::make()->title('وضعیت تأیید شماره ثبت شد؛ رضایت کاربر جداگانه لازم است.')->success()->send();
    }

    public function saveAi(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company],['company'=>'required|integer'])->validate();
        app(SecretariatSetup::class)->configureAi(Auth::user(),$this->company,$this->ai);
        Notification::make()->title('سیاست تحلیل هوشمند ثبت شد')->success()->send();
    }

    public function updatedCompany(): void
    {
        abort_unless(static::canAccess(),403);
        $this->executorTargets=[];
        $this->includeUnassigned=false;
        $this->ai=['is_enabled'=>false,'daily_limit'=>12];
        $this->baleToken=''; $this->baleEnabled=false; $this->baleDirectory=false; $this->baleDetails=false;
        if (! $this->company) { return; }
        $bale=\App\Models\SecretariatBaleSetting::where('company_id',$this->company)->first();
        if($bale){$this->baleEnabled=$bale->is_enabled;$this->baleDirectory=$bale->directory_enabled;$this->baleDetails=$bale->directive_details_enabled;}
        $ai=\App\Models\SecretariatAiSetting::where('company_id',$this->company)->first();
        if ($ai) { $this->ai=['is_enabled'=>$ai->is_enabled,'daily_limit'=>$ai->daily_limit]; }
        $setting=SecretariatNotificationSetting::where('company_id',$this->company)->first();
        $this->reminders=$setting ? [
            'is_enabled'=>$setting->is_enabled,'database_enabled'=>$setting->database_enabled,'push_enabled'=>$setting->push_enabled,'sms_enabled'=>$setting->sms_enabled,'sms_daily_cap'=>$setting->sms_daily_cap,
            'quiet_starts_at'=>$setting->quiet_starts_at,'quiet_ends_at'=>$setting->quiet_ends_at,
            'escalation_hours'=>$setting->escalation_hours,'working_days'=>$setting->working_days ?? [0,1,2,3,4,6],
        ] : ['is_enabled'=>false,'database_enabled'=>true,'push_enabled'=>false,'sms_enabled'=>false,'sms_daily_cap'=>3,'quiet_starts_at'=>'18:00','quiet_ends_at'=>'08:00','escalation_hours'=>24,'working_days'=>[0,1,2,3,4,6]];
    }

    public function saveReminders(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company],['company'=>'required|integer'])->validate();
        app(SecretariatSetup::class)->configureReminders(Auth::user(),$this->company,$this->reminders);
        Notification::make()->title('سیاست یادآوری ثبت شد')->success()->send();
    }

    public static function accessControlPermission(): string { return 'management-secretariat-setup.access'; }
    public static function canAccess(): bool { return SecretariatSetup::canConfigure(Auth::user()); }

    public function saveGrant(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company,'target'=>$this->target,'role'=>$this->role],[
            'company'=>'required|integer','target'=>'required|integer','role'=>'required|in:chair,internal_manager,executor,commission_secretary',
        ])->validate();
        app(SecretariatSetup::class)->setMembership(Auth::user(),$this->company,$this->target,SecretariatRole::from($this->role),$this->enabled);
        Notification::make()->title('مجوز اختصاصی ثبت شد')->success()->send();
    }

    public function updatedIncludeUnassigned(): void
    {
        abort_unless(static::canAccess(),403);
        $this->executorTargets=[];
    }

    public function selectAllExecutors(): void
    {
        abort_unless(static::canAccess(),403);
        if (! $this->company) { $this->executorTargets=[]; return; }
        $this->executorTargets=app(SecretariatSetup::class)->executorCandidates(Auth::user(),$this->company,$this->includeUnassigned)
            ->pluck('id')->map(fn($id)=>(string)$id)->all();
    }

    public function saveExecutors(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company],['company'=>'required|integer'])->validate();
        $count=app(SecretariatSetup::class)->enrollExecutors(Auth::user(),$this->company,$this->executorTargets,$this->includeUnassigned);
        $this->executorTargets=[];
        Notification::make()->title($count.' مسئول اجرا ثبت شد')->success()->send();
    }

    public function saveCommission(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company,'templateId'=>$this->templateId,'commissionName'=>$this->commissionName],[
            'company'=>'required|integer','templateId'=>'required|integer','commissionName'=>'required|string|max:191',
        ])->validate();
        app(SecretariatSetup::class)->mapCommission(Auth::user(),$this->company,$this->templateId,$this->commissionName);
        Notification::make()->title('نگاشت کمیسیون ثبت شد')->success()->send();
    }

    public function saveSecretary(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['commissionId'=>$this->commissionId,'target'=>$this->target],['commissionId'=>'required|integer','target'=>'required|integer'])->validate();
        app(SecretariatSetup::class)->setSecretary(Auth::user(),$this->commissionId,$this->target,$this->enabled);
        Notification::make()->title('دبیر کمیسیون تنظیم شد')->success()->send();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(),403);
        $deliverySummary=$this->company?\App\Models\SecretariatNotificationOutbox::whereHas('directive',fn($q)=>$q->where('company_id',$this->company))->where('created_at','>=',now()->subDays(7))->selectRaw('channel,state,COUNT(*) AS total')->groupBy('channel','state')->get():collect();
        $baleStatus=$this->company?\App\Models\SecretariatBaleSetting::where('company_id',$this->company)->first():null;
        return ['executorCandidates'=>$this->company ? app(SecretariatSetup::class)->executorCandidates(Auth::user(),$this->company,$this->includeUnassigned) : collect(),
            'deliverySummary'=>$deliverySummary,'baleStatus'=>$baleStatus,'companies'=>Company::orderBy('name')->pluck('name','id'),'users'=>User::where('is_active',true)->where('id','!=',Auth::id())->orderBy('name')->pluck('name','id'),
            'templates'=>FormTemplate::where('is_active',true)->orderBy('title')->pluck('title','id'),
            'commissions'=>SecretariatCommission::where('is_active',true)->orderBy('name')->pluck('name','id'),
            'members'=>SecretariatMembership::with(['user','company'])->when($this->company,fn($q)=>$q->where('company_id',$this->company))->limit(100)->get()];
    }
}
