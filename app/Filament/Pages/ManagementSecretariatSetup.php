<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\SecretariatSetup;
use App\Enums\SecretariatRole;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\Company;
use App\Models\FormTemplate;
use App\Models\SecretariatCommission;
use App\Models\SecretariatMembership;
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
    public string $role='executor';
    public bool $enabled=true;
    public ?int $templateId=null;
    public string $commissionName='';
    public ?int $commissionId=null;

    public static function accessControlPermission(): string { return 'management-secretariat-setup.access'; }
    public static function canAccess(): bool { return (bool)(Auth::user()?->is_active && Auth::user()?->isDeveloper() && static::moduleAccess()); }

    public function saveGrant(): void
    {
        abort_unless(static::canAccess(),403);
        Validator::make(['company'=>$this->company,'target'=>$this->target,'role'=>$this->role],[
            'company'=>'required|integer','target'=>'required|integer','role'=>'required|in:chair,internal_manager,executor,commission_secretary',
        ])->validate();
        app(SecretariatSetup::class)->setMembership(Auth::user(),$this->company,$this->target,SecretariatRole::from($this->role),$this->enabled);
        Notification::make()->title('مجوز اختصاصی ثبت شد')->success()->send();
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
        return ['companies'=>Company::orderBy('name')->pluck('name','id'),'users'=>User::where('is_active',true)->where('id','!=',Auth::id())->orderBy('name')->pluck('name','id'),
            'templates'=>FormTemplate::where('is_active',true)->orderBy('title')->pluck('title','id'),
            'commissions'=>SecretariatCommission::where('is_active',true)->orderBy('name')->pluck('name','id'),
            'members'=>SecretariatMembership::with(['user','company'])->when($this->company,fn($q)=>$q->where('company_id',$this->company))->limit(100)->get()];
    }
}
