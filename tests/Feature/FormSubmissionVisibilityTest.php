<?php

namespace Tests\Feature;

use App\Enums\AiMessageRole;
use App\Enums\FormSubmissionStatus;
use App\Filament\Pages\AiAssistant;
use App\Filament\Resources\FormSubmissions\Pages\ListFormSubmissions;
use App\Models\AiConversation;
use App\Models\AiProvider;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * "form-submissions.view_any" only opens the form inbox page; it must not
 * widen which submissions the page, the assistant or the dashboard show.
 * Seeing everyone's submissions needs "form-submissions.view_all" (or the
 * admin/developer role).
 */
class FormSubmissionVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('access-control:sync');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $role = Role::create(['name' => 'نقش آزمایشی '.fake()->unique()->numberBetween(1, 99999)]);
        $role->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_the_view_all_permission_is_defined_and_offered_on_the_role_screen(): void
    {
        $this->assertTrue(Permission::where('name', 'form-submissions.view_all')->exists());

        $permissions = \App\Console\Commands\SyncAccessControlPermissions::groupedDefinitions()['فرم‌ساز و گردش‌کار']['form-submissions']['permissions'];

        $this->assertArrayHasKey('form-submissions.view_all', $permissions);
        $this->assertArrayHasKey('form-submissions.view_any', $permissions);
    }

    public function test_a_user_with_only_view_any_sees_just_their_own_submissions(): void
    {
        $me = $this->userWith(['form-submissions.view_any', 'form-submissions.view']);
        $template = FormTemplate::factory()->create();

        $mine = FormSubmission::factory()->create(['form_template_id' => $template->id, 'submitted_by' => $me->id]);
        $others = FormSubmission::factory()->create(['form_template_id' => $template->id, 'submitted_by' => User::factory()->create()->id]);

        $this->actingAs($me);

        Livewire::test(ListFormSubmissions::class)
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$others]);

        $this->assertFalse($others->isVisibleTo($me));
        $this->assertTrue($mine->isVisibleTo($me));
    }

    public function test_a_user_with_view_all_sees_everyones_submissions(): void
    {
        $manager = $this->userWith(['form-submissions.view_any', 'form-submissions.view', 'form-submissions.view_all']);
        $template = FormTemplate::factory()->create();

        $others = FormSubmission::factory()->create(['form_template_id' => $template->id, 'submitted_by' => User::factory()->create()->id]);

        $this->actingAs($manager);

        Livewire::test(ListFormSubmissions::class)
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$others]);

        $this->assertTrue($others->isVisibleTo($manager));
    }

    public function test_admins_still_see_everyones_submissions(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin']));
        $template = FormTemplate::factory()->create();

        $others = FormSubmission::factory()->create(['form_template_id' => $template->id, 'submitted_by' => User::factory()->create()->id]);

        $this->actingAs($admin);

        Livewire::test(ListFormSubmissions::class)
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$others]);
    }

    public function test_a_user_with_only_view_any_cannot_print_or_open_someone_elses_submission(): void
    {
        $me = $this->userWith(['form-submissions.view_any', 'form-submissions.view']);
        $others = FormSubmission::factory()->create(['submitted_by' => User::factory()->create()->id]);

        $this->actingAs($me)
            ->get(route('form-submissions.print', $others))
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function runAssistantTool(User $user, string $toolName, array $arguments): array
    {
        AiProvider::factory()->active()->create();

        Http::fakeSequence()
            ->push(['choices' => [['message' => [
                'role' => 'assistant',
                'content' => null,
                'tool_calls' => [[
                    'id' => 'call_1',
                    'type' => 'function',
                    'function' => ['name' => $toolName, 'arguments' => json_encode($arguments)],
                ]],
            ]]]])
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'باشه.']]]]);

        $this->actingAs($user);

        Livewire::test(AiAssistant::class)->set('body', 'سؤال')->call('send');

        $toolMessage = AiConversation::sole()->messages->firstWhere('role', AiMessageRole::Tool);

        return json_decode($toolMessage->content, true);
    }

    public function test_the_assistant_hides_other_peoples_submissions_from_a_view_any_only_user(): void
    {
        $me = $this->userWith(['ai-assistant.access', 'ai-assistant.report', 'form-submissions.view_any']);
        $others = FormSubmission::factory()->create([
            'submitted_by' => User::factory()->create()->id,
            'status' => FormSubmissionStatus::PendingApproval,
        ]);

        $payload = $this->runAssistantTool($me, 'summarize_submission_for_decision', ['submission_id' => $others->id]);

        $this->assertArrayHasKey('error', $payload);
        $this->assertArrayNotHasKey('answers', $payload);
    }

    public function test_the_assistant_summary_counts_only_visible_submissions_for_a_view_any_only_user(): void
    {
        $me = $this->userWith(['ai-assistant.access', 'ai-assistant.report', 'form-submissions.view_any']);

        FormSubmission::factory()->count(3)->create([
            'submitted_by' => User::factory()->create()->id,
            'status' => FormSubmissionStatus::PendingApproval,
        ]);
        FormSubmission::factory()->create(['submitted_by' => $me->id, 'status' => FormSubmissionStatus::PendingApproval]);

        $payload = $this->runAssistantTool($me, 'get_form_submissions_summary', []);

        $this->assertSame(1, $payload['pending_total']);
    }

    public function test_the_assistant_shows_everything_to_a_view_all_user(): void
    {
        $manager = $this->userWith(['ai-assistant.access', 'ai-assistant.report', 'form-submissions.view_any', 'form-submissions.view_all']);

        FormSubmission::factory()->count(3)->create([
            'submitted_by' => User::factory()->create()->id,
            'status' => FormSubmissionStatus::PendingApproval,
        ]);

        $payload = $this->runAssistantTool($manager, 'get_form_submissions_summary', []);

        $this->assertSame(3, $payload['pending_total']);
    }
}
