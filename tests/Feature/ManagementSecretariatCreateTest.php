<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveDashboard;
use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\ManagementDirective;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManagementSecretariatCreateTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, SecretariatRole $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        SecretariatMembership::forceCreate(['company_id' => $company->id, 'user_id' => $user->id, 'role' => $role, 'is_active' => true]);
        return $user;
    }

    private function input(Company $company, User $assignee): array
    {
        return ['company_id' => $company->id, 'assigned_to' => $assignee->id, 'title' => 'دستور آزمایشی',
            'description' => 'شرح آزمایشی', 'expected_result' => 'نتیجه آزمایشی',
            'priority' => 'normal', 'due_at' => now()->addDay()->toDateTimeString()];
    }

    public function test_create_uses_authenticated_issuer_and_record_scope(): void
    {
        $company = Company::factory()->create();
        $chair = $this->member($company, SecretariatRole::Chair);
        $employee = $this->member($company, SecretariatRole::Executor);
        $other = $this->member($company, SecretariatRole::Executor);
        $directive = app(DirectiveCreator::class)->create($chair, $this->input($company, $employee) + [
            'issued_by' => $other->id, 'status' => 'closed', 'issuer_role' => 'executor',
        ], true);
        $this->assertSame($chair->id, $directive->issued_by);
        $this->assertSame(ManagementDirectiveStatus::Issued, $directive->status);
        $this->assertSame(SecretariatRole::Chair, $directive->issuer_role);
        $this->assertSame('issued', $directive->events()->sole()->event_type);
        $this->assertSame(1, app(DirectiveDashboard::class)->snapshot($employee)['open']);
        $this->assertSame(0, app(DirectiveDashboard::class)->snapshot($other)['open']);
    }

    public function test_create_rejects_assignee_outside_company(): void
    {
        $company = Company::factory()->create();
        $otherCompany = Company::factory()->create();
        $chair = $this->member($company, SecretariatRole::Chair);
        $employee = $this->member($otherCompany, SecretariatRole::Executor);
        try {
            app(DirectiveCreator::class)->create($chair, $this->input($company, $employee), true);
            $this->fail('Cross-company user should be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assigned_to', $e->errors());
        }
        $this->assertSame(0, ManagementDirective::count());
    }
}
