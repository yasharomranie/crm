<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use App\Models\ManagementDirective;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Explicit company-scoped authority: do not use the legacy broad Gate
 * fallback for this domain. Every external channel and UI must call here.
 */
final class DirectiveAccess
{
    public function membership(User $user, int $companyId): ?SecretariatMembership
    {
        if (! $user->is_active) { return null; }

        return SecretariatMembership::query()->where('company_id', $companyId)
            ->where('user_id', $user->id)->where('is_active', true)->first();
    }

    public function visible(User $user): Builder
    {
        $query = ManagementDirective::query();
        if (! $user->is_active) { return $query->whereRaw('1 = 0'); }

        $memberships = SecretariatMembership::query()->where('user_id', $user->id)
            ->where('is_active', true)->get();
        if ($memberships->isEmpty()) { return $query->whereRaw('1 = 0'); }

        return $query->where(function (Builder $all) use ($memberships, $user): void {
            foreach ($memberships as $membership) {
                $all->orWhere(function (Builder $company) use ($membership, $user): void {
                    $company->where('company_id', $membership->company_id);
                    if ($membership->role === SecretariatRole::Chair) { return; }
                    $company->where(function (Builder $visibility) use ($membership, $user): void {
                        $visibility->where('issued_by', $user->id)
                            ->orWhere(function (Builder $assigned) use ($user): void {
                                $assigned->where('status', '!=', ManagementDirectiveStatus::Draft->value)
                                    ->where(function (Builder $participants) use ($user): void {
                                        $participants->where('assigned_to', $user->id)->orWhere('supervisor_id', $user->id);
                                    });
                            });
                        if ($membership->role === SecretariatRole::InternalManager) {
                            $visibility->orWhere(fn (Builder $internal) => $internal->where('confidential', false)
                                ->where('status', '!=', ManagementDirectiveStatus::Draft->value));
                        }
                    });
                });
            }
        });
    }

    public function canView(User $user, ManagementDirective $directive): bool
    {
        return $this->visible($user)->whereKey($directive->getKey())->exists();
    }

    public function canIssue(User $user, int $companyId): bool
    {
        return $this->membership($user, $companyId)?->role->canIssue() ?? false;
    }

    public function canClose(User $user, ManagementDirective $directive): bool
    {
        $membership = $this->membership($user, (int) $directive->company_id);

        return $membership !== null && $membership->role === $directive->issuer_role
            && $membership->role->canIssue() && (int) $directive->issued_by === (int) $user->id
            && $directive->status === ManagementDirectiveStatus::AwaitingReview;
    }
}
