<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\DirectiveDashboard;
use App\Domain\ManagementSecretariat\DirectiveAccess;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Domain\ManagementSecretariat\DirectiveExtras;
use App\Domain\ManagementSecretariat\DirectiveReportQuery;
use Livewire\WithFileUploads;
use App\Models\ManagementDirective;
use App\Enums\SecretariatRole;
use Livewire\Attributes\Locked;
use Filament\Notifications\Notification;
use App\Models\SecretariatMembership;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ManagementSecretariatDashboard extends Page
{
    use HasAccessControlledPage { canAccess as private moduleAccess; }
    use WithFileUploads;

    public static function accessControlPermission(): string { return 'management-secretariat-dashboard.access'; }

    protected string $view = 'filament.pages.management-secretariat-dashboard';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;
    protected static string|\UnitEnum|null $navigationGroup = 'دبیرخانه هوشمند مدیریت';
    protected static ?string $navigationLabel = 'داشبورد مدیریتی';
    protected static ?string $title = 'دبیرخانه هوشمند مدیریت';
    protected static ?int $navigationSort = 1;

    public function mount(): void
    {
        $id=request()->query('directive');
        if (is_string($id) && \Illuminate\Support\Str::isUuid($id) && static::canOperate()) {
            $record=app(DirectiveAccess::class)->visible(Auth::user())->where('public_id',$id)->first();
            if ($record) {
                $this->companyFilter=(int)$record->company_id;
                $this->openDirective($id);
            }
        }
    }

    public ?int $companyFilter = null;
    #[Locked]
    public string $inboxFilter = 'active';
    public array $filterDraft = ['period'=>'all','state'=>'all'];
    #[Locked]
    public array $activeFilters = ['period'=>'all','state'=>'all'];
    #[Locked]
    public int $resultPage = 1;

    public function updatedCompanyFilter(): void
    {
        $this->resultPage=1;
        $this->inboxFilter='active';
        $this->closeDirective();
    }

    public function setInboxFilter(string $filter): void
    {
        abort_unless(static::canOperate(),403);
        abort_unless(in_array($filter,['active','new','working','review','history'],true),422);
        $this->inboxFilter=$filter;
        $this->resultPage=1;
    }

    /** Mixed-role users retain the management layout unless filtering an executor-only company. */
    public static function isEmployeeView(?int $company = null): bool
    {
        $user=Auth::user();
        if (! $user || ! $user->is_active) { return false; }
        $memberships=SecretariatMembership::where('user_id',$user->id)->where('is_active',true);
        if (! (clone $memberships)->exists()) { return false; }
        if (! (clone $memberships)->where('role','!=',SecretariatRole::Executor->value)->exists()) { return true; }
        if ($company === null) { return false; }
        $scoped=(clone $memberships)->where('company_id',$company);
        return (clone $scoped)->exists() && ! (clone $scoped)->where('role','!=',SecretariatRole::Executor->value)->exists();
    }

    public static function getNavigationLabel(): string
    {
        return static::isEmployeeView() ? 'دستورهای من' : 'داشبورد مدیریتی';
    }

    public static function pendingNavigationCount(): int
    {
        if (! static::canAccess() || ! static::hasMembership()) { return 0; }
        return app(DirectiveDashboard::class)->pendingReceiptCount(Auth::user());
    }

    public function getTitle(): string
    {
        return static::isEmployeeView($this->companyFilter) ? 'دستورهای کاری من' : 'دبیرخانه هوشمند مدیریت';
    }

    public function filters(): array
    {
        return $this->activeFilters + ($this->companyFilter ? ['company'=>$this->companyFilter] : []);
    }

    public function applyFilters(): void
    {
        abort_unless(static::canOperate(),403);
        app(DirectiveReportQuery::class)->base(Auth::user(),$this->filterDraft + ($this->companyFilter?['company'=>$this->companyFilter]:[]));
        $this->activeFilters=array_filter($this->filterDraft,fn($v)=>$v!==null && $v!=='');
        // Explicit whitelist avoids forwarding extra Livewire keys into report routes.
        $this->activeFilters=array_intersect_key($this->activeFilters,array_flip(['department','assignee','issuer_role','priority','period','state','from','to','search']));
        $this->resultPage=1;
    }

    public function filterState(string $state): void
    {
        $this->filterDraft['state']=$state;
        $this->applyFilters();
    }

    public function drilldown(string $kind,int $id): void
    {
        abort_unless(in_array($kind,['department','assignee'],true) && $id>0,422);
        $this->filterDraft[$kind]=$id;
        $this->applyFilters();
    }

    public function nextResults(): void { $this->resultPage=min(100000,$this->resultPage+1); }
    public function previousResults(): void { $this->resultPage=max(1,$this->resultPage-1); }

    public function filterChoices(string $kind): array
    {
        abort_unless(static::canOperate(),403);
        abort_unless(in_array($kind,['department','assignee'],true),422);
        $column=$kind==='department'?'department_id':'assigned_to';
        return app(DirectiveAccess::class)->visible(Auth::user())->whereNotNull($column)
            ->when($this->companyFilter,fn($q)=>$q->where('company_id',$this->companyFilter))
            ->select($column)->distinct()->with($kind)->get()
            ->filter(fn($record)=>$record->{$kind}!==null)->mapWithKeys(fn($record)=>[$record->{$column}=>$record->{$kind}->name])->all();
    }
    #[Locked]
    public ?string $selectedPublicId = null;
    public ?int $linkedTask=null;
    public string $note = '';
    public int $progress = 0;
    public string $newDue = '';
    public string $extensionNote = '';
    public ?int $targetUser = null;
    public string $itemTitle = '';
    public string $itemKind = 'checklist';
    public ?int $itemAssignee = null;
    public ?string $itemDue = null;
    public $evidence = null;
    public array $subtaskNotes = [];

    public function participantChoices(): array
    {
        $record = $this->selected();
        $user = Auth::user();
        if (! $record || ! in_array((int)$user->id,[(int)$record->issued_by,(int)$record->supervisor_id],true)) { return []; }
        return SecretariatMembership::where('company_id',$record->company_id)->where('is_active',true)
            ->whereHas('user',fn($q)=>$q->where('is_active',true))->with('user')->get()
            ->mapWithKeys(fn($m)=>[$m->user_id=>$m->user->name])->all();
    }

    public function addWorkItem(): void
    {
        abort_unless(static::canOperate(),403);
        $record=$this->selected();
        abort_unless($record,404);
        app(DirectiveExtras::class)->addWorkItem(Auth::user(),$record,[
            'title'=>$this->itemTitle,'kind'=>$this->itemKind,'assigned_to'=>$this->itemAssignee,'due_at'=>$this->itemDue ? \App\Domain\ManagementSecretariat\DirectiveDates::parse($this->itemDue,'itemDue') : null,
        ]);
        $this->itemTitle=''; $this->itemAssignee=null; $this->itemDue=null;
        Notification::make()->title('آیتم ثبت شد')->success()->send();
    }

    public function completeWorkItem(int $id): void
    {
        abort_unless(static::canOperate(),403);
        app(DirectiveExtras::class)->completeWorkItem(Auth::user(),$id,$this->subtaskNotes[$id] ?? $this->note);
        unset($this->subtaskNotes[$id]);
        Notification::make()->title('نتیجه زیرکار ثبت شد')->success()->send();
    }

    public function uploadEvidence(): void
    {
        abort_unless(static::canOperate(),403);
        $record=$this->selected();
        abort_unless($record,404);
        $this->validate(['evidence'=>'required|file|max:10240']);
        app(DirectiveExtras::class)->upload(Auth::user(),$record,$this->evidence);
        $this->reset('evidence');
        Notification::make()->title('مستند ثبت شد')->success()->send();
    }

    public function openDirective(string $id): void
    {
        abort_unless(static::canOperate(), 403);
        $record = app(DirectiveAccess::class)->visible(Auth::user())->where('public_id', $id)->first();
        abort_unless($record, 404);
        $this->selectedPublicId = $record->public_id;
        $this->progress = min($record->progress, 99);
        $this->note = '';
        $this->newDue = '';
        $this->extensionNote = '';
        $this->targetUser = $record->assigned_to;
        $this->linkedTask=$record->task_id;
        $this->dispatch('secretariat-directive-opened');
    }

    public function closeDirective(): void
    {
        $this->selectedPublicId=null;
        $this->reset('note','newDue','extensionNote','progress','linkedTask','targetUser','evidence','itemTitle','itemAssignee','itemDue');
        $this->resetErrorBag();
    }

    private function selected(): ?ManagementDirective
    {
        return $this->selectedPublicId === null ? null : app(DirectiveAccess::class)->visible(Auth::user())
            ->where('public_id', $this->selectedPublicId)->with(['issuer','assignee','supervisor','department'])->firstOrFail();
    }

    public function taskChoices(): array
    {
        $directive=$this->selected();
        return $directive?app(\App\Domain\ManagementSecretariat\DirectiveTaskLink::class)->choices(Auth::user(),$directive):[];
    }

    public function linkTask(bool $unlink=false): void
    {
        abort_unless(static::canOperate(),403);
        $directive=$this->selected();
        abort_unless($directive,404);
        abort_if(! $unlink && ! $this->linkedTask,422);
        app(\App\Domain\ManagementSecretariat\DirectiveTaskLink::class)->link(Auth::user(),$directive,$unlink?null:$this->linkedTask,$this->note);
        $this->note=''; if($unlink)$this->linkedTask=null;
        Notification::make()->title('ارتباط تسک ثبت شد')->success()->send();
    }

    public function requestEmployeeExtension(): void
    {
        abort_unless(static::canOperate(),403);
        $directive=$this->selected();
        abort_unless($directive,404);
        abort_unless((int)$directive->assigned_to === (int)Auth::id(),403);
        $this->resetErrorBag();
        $this->validate(['extensionNote'=>'required|string|max:4000','newDue'=>'required|string'],[
            'extensionNote.required'=>'دلیل درخواست تمدید را بنویسید.',
            'extensionNote.max'=>'دلیل تمدید حداکثر ۴۰۰۰ نویسه باشد.',
            'newDue.required'=>'مهلت پیشنهادی را وارد کنید.',
        ]);
        app(DirectiveWorkflow::class)->requestExtension(Auth::user(),$directive,\App\Domain\ManagementSecretariat\DirectiveDates::parse($this->newDue),$this->extensionNote);
        $this->reset('extensionNote','newDue');
        Notification::make()->title('درخواست تمدید ثبت شد')->success()->send();
    }

    public function perform(string $action): void
    {
        abort_unless(static::canOperate(), 403);
        $this->resetErrorBag();
        $directive = $this->selected();
        abort_unless($directive, 404);
        $actor = Auth::user();
        $workflow = app(DirectiveWorkflow::class);
        if (in_array($action,['report','block','submit','extend','change_due','reassign','cancel','reopen','return','close'],true)) {
            $max=in_array($action,['extend','change_due','reassign','cancel','reopen'],true)?4000:12000;
            $rules=['note'=>'required|string|max:'.$max];
            if (in_array($action,['report','block'],true)) { $rules['progress']='required|integer|min:0|max:99'; }
            $this->validate($rules,[
                'note.required'=>'متن گزارش یا دلیل اقدام را وارد کنید.',
                'note.max'=>'متن گزارش یا دلیل اقدام حداکثر '.$max.' نویسه باشد.',
                'progress.required'=>'درصد پیشرفت را وارد کنید.',
                'progress.integer'=>'درصد پیشرفت باید عدد صحیح باشد.',
                'progress.min'=>'درصد پیشرفت نمی‌تواند کمتر از صفر باشد.',
                'progress.max'=>'برای گزارش پیشرفت، عدد ۰ تا ۹۹ را وارد کنید.',
            ]);
        }
        match ($action) {
            'issue_draft' => $workflow->issueDraft($actor,$directive,(int)$this->targetUser,\App\Domain\ManagementSecretariat\DirectiveDates::parse($this->newDue)),
            'reassign' => $workflow->reassign($actor,$directive,(int)$this->targetUser,$this->note),
            'cancel' => $workflow->cancel($actor,$directive,$this->note),
            'reopen' => $workflow->reopen($actor,$directive,\App\Domain\ManagementSecretariat\DirectiveDates::parse($this->newDue),$this->note),
            'receive' => $workflow->receive($actor,$directive),
            'start' => $workflow->start($actor,$directive),
            'report' => $workflow->report($actor,$directive,$this->note,$this->progress),
            'block' => $workflow->report($actor,$directive,$this->note,$this->progress,true),
            'submit' => $workflow->submit($actor,$directive,$this->note),
            'extend' => $workflow->requestExtension($actor,$directive,\App\Domain\ManagementSecretariat\DirectiveDates::parse($this->newDue),$this->note),
            'change_due' => $workflow->changeDueDate($actor,$directive,\App\Domain\ManagementSecretariat\DirectiveDates::parse($this->newDue),$this->note),
            'return' => $workflow->review($actor,$directive,false,$this->note),
            'close' => $workflow->review($actor,$directive,true,$this->note),
            default => abort(422),
        };
        $this->note = '';
        $this->newDue = '';
        Notification::make()->title('اقدام ثبت شد')->success()->send();
        $this->dispatch('secretariat-inbox-changed');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        return $user && $user->is_active && static::moduleAccess()
            && ($user->hasRole('admin') || $user->checkPermissionTo(static::accessControlPermission()) || static::hasMembership());
    }

    private static function hasMembership(): bool
    {
        return Auth::check() && SecretariatMembership::where('user_id', Auth::id())->where('is_active', true)->exists();
    }

    private static function canOperate(): bool
    {
        return static::canAccess() && static::hasMembership();
    }

    public function companies(): array
    {
        abort_unless(static::canOperate(), 403);
        return SecretariatMembership::where('user_id', Auth::id())->where('is_active', true)->with('company')->get()
            ->mapWithKeys(fn ($member) => [$member->company_id => $member->company->name])->all();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        if (! static::hasMembership()) {
            return ['hasMembership' => false];
        }
        $employeeView=static::isEmployeeView($this->companyFilter);
        $dashboard=app(DirectiveDashboard::class);
        return ['hasMembership'=>true,'employeeView'=>$employeeView,
            'snapshot'=>$employeeView ? null : $dashboard->snapshot(Auth::user(),$this->companyFilter,$this->activeFilters,$this->resultPage),
            'inbox'=>$employeeView ? $dashboard->employeeInbox(Auth::user(),$this->companyFilter,$this->inboxFilter,$this->resultPage) : null,
            'selected'=>$this->selected(),
            'mySubtasks'=>app(DirectiveExtras::class)->mySubtasks(Auth::user())->orderBy('due_at')->limit(50)->get()];
    }
}
