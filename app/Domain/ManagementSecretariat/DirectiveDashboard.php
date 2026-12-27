<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Models\User;

final class DirectiveDashboard
{
    public function __construct(private readonly DirectiveAccess $access) {}

    public function snapshot(User $user, ?int $company = null): array
    {
        $base = $this->access->visible($user)
            ->when($company !== null, fn ($query) => $query->where('company_id', $company));
        $open = (clone $base)->whereNotIn('status', [Status::Draft->value, Status::Closed->value, Status::Cancelled->value]);
        $overdue = (clone $open)->whereNotNull('due_at')->where('due_at', '<', now());
        $review = (clone $base)->where('issued_by', $user->id)->where('status', Status::AwaitingReview->value);
        // No made-up metrics: counts are queries against the same scoped dataset.
        return [
            'open' => (clone $open)->count(),
            'new' => (clone $open)->where('status', Status::Issued->value)->count(),
            'in_progress' => (clone $open)->where('status', Status::InProgress->value)->count(),
            'overdue' => (clone $overdue)->count(),
            'critical' => (clone $open)->where('priority', 'critical')->count(),
            'review' => (clone $review)->count(),
            'closed' => (clone $base)->where('status', Status::Closed->value)->count(),
            'overdue_rows' => (clone $overdue)->with(['assignee', 'department', 'issuer'])->orderBy('due_at')->limit(30)->get(),
            'recent' => (clone $base)->with(['assignee', 'department', 'issuer'])->latest('id')->limit(30)->get(),
            'by_department' => (clone $open)->selectRaw('department_id, COUNT(*) AS open_count, SUM(CASE WHEN due_at < ? THEN 1 ELSE 0 END) AS overdue_count', [now()])
                ->groupBy('department_id')->with('department')->orderByDesc('overdue_count')->get(),
            'by_assignee' => (clone $open)->selectRaw('assigned_to, COUNT(*) AS open_count, SUM(CASE WHEN due_at < ? THEN 1 ELSE 0 END) AS overdue_count', [now()])
                ->groupBy('assigned_to')->with('assignee')->orderByDesc('overdue_count')->get(),
        ];
    }
}
