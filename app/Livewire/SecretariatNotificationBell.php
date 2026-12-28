<?php

namespace App\Livewire;

use App\Domain\ManagementSecretariat\SecretariatInbox;
use App\Filament\Pages\ManagementSecretariatDashboard;
use App\Filament\Pages\ManagementSecretariatReports;
use App\Models\SecretariatMembership;
use App\Notifications\SecretariatDirectiveReminder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Attributes\Locked;

final class SecretariatNotificationBell extends Component
{
    #[Locked] public bool $open=false;
    #[Locked] public int $limit=15;

    private function permissions(): array
    {
        $user=Auth::user();
        if (!$user?->is_active || !Schema::hasTable('notifications') ||
            !SecretariatMembership::where('user_id',$user->id)->where('is_active',true)->exists()) {
            return [false,false];
        }
        return [ManagementSecretariatDashboard::canAccess(),ManagementSecretariatReports::canAccess()];
    }

    public function toggle(): void
    {
        [$directives,$reports]=$this->permissions();
        abort_unless($directives||$reports,403);
        $this->open=!$this->open;
        if ($this->open) { $this->limit=15; }
    }

    public function close(): void { $this->open=false; }

    public function more(): void
    {
        [$directives,$reports]=$this->permissions();
        abort_unless($this->open && ($directives||$reports),403);
        $this->limit=min(100,$this->limit+15);
    }

    public function markRead(string $id): void
    {
        [$directives,$reports]=$this->permissions();
        abort_unless(($directives||$reports) && Str::isUuid($id),403);
        app(SecretariatInbox::class)->markRead(Auth::user(),$id,$directives,$reports);
    }

    public function openNotification(string $id): void
    {
        [$directives,$reports]=$this->permissions();
        abort_unless(($directives||$reports) && Str::isUuid($id),403);
        $notice=app(SecretariatInbox::class)->markRead(Auth::user(),$id,$directives,$reports);
        if ($notice->type===SecretariatDirectiveReminder::class) {
            $publicId=$notice->data['directive']??null;
            $this->redirect(ManagementSecretariatDashboard::getUrl(Str::isUuid((string)$publicId)?['directive'=>$publicId]:[]));
        } else {
            $this->redirect(ManagementSecretariatReports::getUrl());
        }
    }

    public function render()
    {
        [$directives,$reports]=$this->permissions();
        $allowed=$directives||$reports;
        $unread=0;$notices=collect();$hasMore=false;
        if ($allowed) {
            $query=app(SecretariatInbox::class)->query(Auth::user(),$directives,$reports);
            $unread=(clone $query)->whereNull('read_at')->count();
            if ($this->open) {
                $notices=(clone $query)->orderByDesc('created_at')->orderByDesc('id')->limit($this->limit+1)->get();
                $hasMore=$notices->count()>$this->limit && $this->limit<100;
                $notices=$notices->take($this->limit);
            }
        }
        return view('livewire.secretariat-notification-bell',compact('allowed','unread','notices','hasMore'));
    }
}
