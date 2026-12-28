<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\DirectiveAccess;
use App\Domain\ManagementSecretariat\SecretariatAssistant;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\SecretariatMembership;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

class ManagementSecretariatAssistant extends Page
{
    use HasAccessControlledPage { canAccess as private moduleAccess; }

    protected string $view='filament.pages.management-secretariat-assistant';
    protected static string|BackedEnum|null $navigationIcon=Heroicon::OutlinedSparkles;
    protected static string|\UnitEnum|null $navigationGroup='دبیرخانه هوشمند مدیریت';
    protected static ?string $navigationLabel='دبیر هوشمند';
    protected static ?string $title='دبیر هوشمند پیگیری مدیریت';
    protected static ?int $navigationSort=8;
    public ?int $company=null;
    public string $question='';
    public string $period='all';
    public ?int $department=null;
    public ?int $assignee=null;
    #[Locked] public array $askedFilters=[];
    public function updatedCompany(): void { $this->department=null;$this->assignee=null; }
    public bool $analyzeWithAi=false;
    #[Locked] public string $asked='';
    #[Locked] public ?int $askedCompany=null;
    #[Locked] public string $askedPeriod='all';
    #[Locked] public ?string $suggestion=null;

    public static function accessControlPermission(): string { return 'management-secretariat-assistant.access'; }
    public static function canAccess(): bool
    {
        $user=Auth::user();
        return (bool)($user?->is_active && static::moduleAccess() && SecretariatMembership::where('user_id',$user->id)->where('is_active',true)->exists());
    }
    public function ask(): void
    {
        abort_unless(static::canAccess(),403);
        $data=Validator::make(['company'=>$this->company,'question'=>$this->question,'period'=>$this->period],[
            'company'=>'required|integer','question'=>'required|string|max:500','period'=>'required|in:all,today,week,month'])->validate();
        $service=app(SecretariatAssistant::class);
        $result=$this->analyzeWithAi?$service->analyze(Auth::user(),$data['company'],$data['question'],['period'=>$data['period'],'department'=>$this->department,'assignee'=>$this->assignee]):$service->evidence(Auth::user(),$data['company'],$data['question'],['period'=>$data['period'],'department'=>$this->department,'assignee'=>$this->assignee]);
        $this->asked=$data['question'];
        $this->askedCompany=$data['company'];
        $this->askedPeriod=$data['period'];
        $this->askedFilters=['period'=>$data['period'],'department'=>$this->department,'assignee'=>$this->assignee];
        $this->suggestion=$result['suggestion']??null;
    }
    protected function getViewData(): array
    {
        abort_unless(static::canAccess(),403);
        $companies=SecretariatMembership::where('user_id',Auth::id())->where('is_active',true)->with('company')->get()->pluck('company.name','company_id');
        $choices=$this->company && app(DirectiveAccess::class)->membership(Auth::user(),$this->company)?app(SecretariatAssistant::class)->choices(Auth::user(),$this->company):['department'=>[],'assignee'=>[]];
        $result=$this->askedCompany && app(DirectiveAccess::class)->membership(Auth::user(),$this->askedCompany)
            ? app(SecretariatAssistant::class)->evidence(Auth::user(),$this->askedCompany,$this->asked,$this->askedFilters ?: ['period'=>$this->askedPeriod]) : null;
        return compact('companies','result','choices');
    }
}
