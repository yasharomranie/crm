<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveAccess;
use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\ManagementDirective;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagementSecretariatAccessTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, SecretariatRole $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        SecretariatMembership::forceCreate([
            'company_id' => $company->id, 'user_id' => $user->id,
            'role' => $role, 'is_active' => true,
        ]);
        return $user;
    }

    private function directive(Company $company, User $issuer, SecretariatRole $role, array $fields = []): ManagementDirective
    {
        return ManagementDirective::forceCreate(array_replace([
            'company_id' => $company->id, 'issued_by' => $issuer->id,
            'issuer_role' => $role, 'title' => 'آزمون مصنوعی',
            'description' => 'شرح آزمون', 'expected_result' => 'نتیجه مستند',
            'status' => ManagementDirectiveStatus::AwaitingReview,
            'due_at' => now()->subDay(),
        ], $fields));
    }

    public function test_explicit_scope_and_issuer_controls(): void
    {
        $company = Company::factory()->create();
        $otherCompany = Company::factory()->create();
        $chair = $this->member($company, SecretariatRole::Chair);
        $internal = $this->member($company, SecretariatRole::InternalManager);
        $worker = $this->member($company, SecretariatRole::Executor);
        $otherChair = $this->member($otherCompany, SecretariatRole::Chair);
        $unrelated = User::factory()->create(['is_active' => true]);
        $access = app(DirectiveAccess::class);

        $ordinary = $this->directive($company, $chair, SecretariatRole::Chair, ['assigned_to' => $worker->id]);
        $secret = $this->directive($company, $chair, SecretariatRole::Chair, ['confidential' => true]);
        $internalOrder = $this->directive($company, $internal, SecretariatRole::InternalManager);
        $privateDraft = $this->directive($company, $chair, SecretariatRole::Chair, [
            'assigned_to' => $worker->id, 'status' => ManagementDirectiveStatus::Draft,
        ]);
        $foreign = $this->directive($otherCompany, $otherChair, SecretariatRole::Chair);

        $this->assertTrue($access->canView($chair, $secret));
        $this->assertTrue($access->canView($internal, $ordinary));
        $this->assertFalse($access->canView($internal, $secret));
        $this->assertFalse($access->canView($internal, $privateDraft));
        $this->assertTrue($access->canView($worker, $ordinary));
        $this->assertFalse($access->canView($worker, $privateDraft));
        $this->assertFalse($access->canView($worker, $internalOrder));
        $this->assertFalse($access->canView($chair, $foreign));
        $this->assertFalse($access->canView($unrelated, $ordinary));
        $this->assertFalse($access->canIssue($unrelated, $company->id));
        $this->assertTrue($access->canIssue($internal, $company->id));
        $this->assertTrue($access->canClose($chair, $ordinary));
        $this->assertFalse($access->canClose($internal, $ordinary));
        $this->assertFalse($access->canClose($worker, $ordinary));
        $this->assertTrue($access->canClose($internal, $internalOrder));
        $this->assertTrue($ordinary->isOverdue());
        $this->assertFalse($privateDraft->isOverdue());

        $worker->update(['is_active' => false]);
        $this->assertFalse($access->canView($worker->fresh(), $ordinary));
    }
}
