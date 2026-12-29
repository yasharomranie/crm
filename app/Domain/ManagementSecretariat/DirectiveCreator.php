<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus;
use App\Models\Department;
use App\Models\ManagementDirective;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DirectiveCreator
{
    public function __construct(private readonly DirectiveAccess $access) {}

    /** Create only validated direct drafts or issued instructions. Never accepts arbitrary status or owner. */
    public function create(User $actor, array $input, bool $issue = false, ?string $operationId = null): ManagementDirective
    {
        abort_unless($operationId === null || Str::isUuid($operationId), 422);
        $data = Validator::make($input, [
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'assigned_to' => [$issue ? 'required' : 'nullable', 'integer', 'exists:users,id'],
            'supervisor_id' => ['nullable', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:191'],
            'description' => ['required', 'string', 'max:12000'],
            'expected_result' => ['required', 'string', 'max:6000'],
            'priority' => ['required', Rule::in(['normal', 'important', 'urgent', 'critical'])],
            'confidential' => ['nullable', 'boolean'],
            'due_at' => [$issue ? 'required' : 'nullable', 'date', 'after:now'],
        ])->validate();

        return DB::transaction(function () use ($actor, $data, $issue, $operationId): ManagementDirective {
            $companyId = (int) $data['company_id'];
            $member = $this->access->membership($actor, $companyId);
            abort_unless($member?->role->canIssue(), 403);
            if (isset($data['department_id']) && ! Department::whereKey($data['department_id'])->where('company_id', $companyId)->exists()) {
                throw ValidationException::withMessages(['department_id' => 'واحد متعلق به سازمان انتخاب‌شده نیست.']);
            }
            foreach (['assigned_to', 'supervisor_id'] as $field) {
                if (! empty($data[$field])) {
                    $target = User::whereKey($data[$field])->where('is_active', true)->first();
                    if (! $target || ! $this->access->membership($target, $companyId)) {
                        throw ValidationException::withMessages([$field => 'کاربر فعال و مجاز در این سازمان را انتخاب کنید.']);
                    }
                }
            }

            if (isset($data['assigned_to']) && (int) $data['assigned_to'] === (int) $actor->id) {
                throw ValidationException::withMessages(['assigned_to' => 'صادرکننده نمی‌تواند مسئول اجرای قابل تأیید توسط خودش باشد.']);
            }
            $directive = ManagementDirective::forceCreate([
                'public_id' => $operationId,
                'company_id' => $companyId,
                'department_id' => $data['department_id'] ?? null,
                'assigned_to' => $data['assigned_to'] ?? null,
                'supervisor_id' => $data['supervisor_id'] ?? null,
                'issued_by' => $actor->id,
                'issuer_role' => $member->role->value,
                'title' => $data['title'],
                'description' => $data['description'],
                'expected_result' => $data['expected_result'],
                'priority' => $data['priority'],
                'confidential' => $data['confidential'] ?? false,
                'due_at' => $data['due_at'] ?? null,
                'status' => $issue ? ManagementDirectiveStatus::Issued : ManagementDirectiveStatus::Draft,
                'issued_at' => $issue ? now() : null,
            ]);

            $directive->events()->create([
                'actor_id' => $actor->id, 'event_type' => $issue ? 'issued' : 'draft_created',
                'occurred_at' => now(),
            ]);

            return $directive;
        });
    }
}
