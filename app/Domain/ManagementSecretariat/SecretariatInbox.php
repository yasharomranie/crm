<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\User;
use App\Models\SecretariatMembership;
use App\Notifications\SecretariatDirectiveReminder;
use App\Notifications\SecretariatReportReady;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;

final class SecretariatInbox
{
    public function __construct(private readonly DirectiveAccess $access) {}

    /** Old and new Laravel notification records are included; do not require Filament's payload format. */
    public function query(User $user,bool $directives,bool $reports): Builder
    {
        $query=$user->notifications()->getQuery();
        if (!$user->is_active || (!$directives && !$reports) || !SecretariatMembership::where('user_id',$user->id)->where('is_active',true)->exists()) { return $query->whereRaw('1 = 0'); }
        return $query->where(function (Builder $allowed) use ($user,$directives,$reports): void {
            if ($directives) {
                $allowed->orWhere(fn(Builder $branch)=>$branch
                    ->where('type',SecretariatDirectiveReminder::class)
                    ->whereIn('data->directive',$this->access->visible($user)->select('public_id')));
            }
            if ($reports) {
                $allowed->orWhere('type',SecretariatReportReady::class);
            }
        });
    }

    /** Access is recalculated at action time; notification ownership is part of the relation. */
    public function markRead(User $user,string $id,bool $directives,bool $reports): DatabaseNotification
    {
        $notice=$this->query($user,$directives,$reports)->whereKey($id)->firstOrFail();
        $notice->markAsRead();
        return $notice;
    }
}
