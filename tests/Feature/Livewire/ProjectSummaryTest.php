<?php

namespace Tests\Feature\Livewire;

use App\Jobs\Projects\GenerateProjectSummaryJob;
use App\Livewire\Projects\ResearchOverview\ProjectSummary;
use App\Models\ProjectSummary as SavedProjectSummary;
use App\Models\User;
use Facades\Tests\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectSummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['project_summary.enabled' => true]);
        Queue::fake();
    }

    public function test_owner_and_member_can_request_and_see_saved_summary_without_duplicate_jobs(): void
    {
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $member = User::factory()->create();
        $project->team->members()->attach($member);
        $this->actingAs($owner);

        $component = Livewire::test(ProjectSummary::class, ['project' => $project])
            ->assertSet('stage', 'idle')->assertSee('Generate summary');
        Queue::assertNotPushed(GenerateProjectSummaryJob::class);
        $component->call('generate')->assertSet('stage', 'queued')->assertSee('Summary queued.');

        $this->actingAs($member);
        Livewire::test(ProjectSummary::class, ['project' => $project])
            ->assertSet('stage', 'queued')->call('generate')->assertSet('stage', 'queued');
        Queue::assertPushed(GenerateProjectSummaryJob::class, 1);

        SavedProjectSummary::query()->where('project_id', $project->id)->update([
            'stage' => 'completed', 'summary' => 'Saved summary', 'generated_at' => now(),
        ]);
        Livewire::test(ProjectSummary::class, ['project' => $project])
            ->assertSee('Saved summary')->assertSee('Generate again');
    }

    public function test_polling_shows_progress_failure_and_recovery_with_the_previous_result(): void
    {
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $saved = SavedProjectSummary::query()->create([
            'project_id' => $project->id, 'summary' => 'Old result', 'stage' => 'completed',
            'generated_at' => now(), 'sources' => ['text_truncated' => true],
        ]);
        $this->actingAs($owner);
        $component = Livewire::test(ProjectSummary::class, ['project' => $project])
            ->call('generate')->assertSet('stage', 'queued')->assertSee('Old result')
            ->assertSee('Showing the last successful summary.')->assertSeeHtml('wire:poll.3s="refreshSummary"');

        $saved->update(['stage' => 'building']);
        $component->call('refreshSummary')->assertSee('Gathering project metadata...')->assertSee('Old result');
        $saved->update(['stage' => 'generating']);
        $component->call('refreshSummary')->assertSee('Generating summary...')->assertSee('Old result');
        $saved->update(['stage' => 'failed', 'error' => 'timeout']);
        $component->call('refreshSummary')->assertSee('The summary request timed out.')
            ->assertSee('Old result')->assertSee('Some source records or text were omitted or shortened due to size limits.');
        $component->call('generate')->assertSet('stage', 'queued')->assertSet('error', null)->assertSee('Old result');
        $saved->update(['stage' => 'completed', 'error' => null, 'summary' => 'New result', 'sources' => ['text_truncated' => false]]);
        $component->call('refreshSummary')->assertSee('New result')->assertDontSee('Old result')
            ->assertSet('truncated', false)->assertDontSee('Showing the last successful summary.');
        Queue::assertPushed(GenerateProjectSummaryJob::class, 2);
    }

    public function test_long_generation_shows_actual_progress_and_can_be_explicitly_retried(): void
    {
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $saved = SavedProjectSummary::query()->create([
            'project_id' => $project->id, 'summary' => 'Old result', 'stage' => 'generating',
            'stage_started_at' => now()->subHours(2), 'sources' => ['records_truncated' => true],
        ]);
        $this->actingAs($owner);
        $component = Livewire::test(ProjectSummary::class, ['project' => $project])
            ->assertSee('Waiting for the first model output')
            ->assertDontSee('Generation stopped responding.')
            ->assertSee('Some source records or text were omitted or shortened due to size limits.')
            ->call('generate')->assertSet('stage', 'generating');
        $saved->update(['progress_at' => now(), 'progress_bytes' => 123]);
        $component->call('refreshSummary')->assertSee('Model output received: 123 bytes.')
            ->assertSee('Last output')->call('retry')->assertSet('stage', 'queued');
        Queue::assertPushed(GenerateProjectSummaryJob::class, 1);
    }

    public function test_failures_are_safe_and_preserve_saved_results(): void
    {
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $saved = SavedProjectSummary::query()->create(['project_id' => $project->id, 'summary' => 'Old result', 'stage' => 'failed']);
        $this->actingAs($owner);
        $component = Livewire::test(ProjectSummary::class, ['project' => $project]);

        foreach ([
            'empty' => 'No project description or research metadata is available to summarize.',
            'invalid' => 'The summary could not be generated from the available data or the model response.',
            'unauthorized' => 'The summary request no longer has access to this project.',
            'private service details' => 'The summary service is unavailable.',
        ] as $error => $message) {
            $saved->update(['error' => $error]);
            $component->call('refreshSummary')->assertSee($message)->assertSee('Old result')
                ->assertDontSee('private service details');
        }
    }

    public function test_saved_output_is_escaped_and_navigation_is_generated_by_the_server(): void
    {
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $output = '<script>alert(1)</script> <a href="https://evil.example">Click</a>';
        SavedProjectSummary::query()->create([
            'project_id' => $project->id, 'stage' => 'completed', 'summary' => $output,
            'sources' => ['navigation' => ['files' => 'https://evil.example']],
        ]);
        $this->actingAs($owner);
        $component = Livewire::test(ProjectSummary::class, ['project' => $project])
            ->assertSeeHtml(e($output))->assertDontSeeHtml($output)->assertDontSeeHtml('href="https://evil.example"');
        foreach (['studies', 'datasets', 'samples', 'processes', 'files'] as $tab) {
            $url = route('projects.research-overview', ['project' => $project->id, 'researchTab' => $tab], false);
            $component->assertSeeHtml('href="'.e($url).'"');
        }
    }

    public function test_disabled_feature_keeps_saved_summary_visible_but_cannot_request(): void
    {
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        SavedProjectSummary::query()->create(['project_id' => $project->id, 'summary' => 'Saved', 'stage' => 'completed']);
        config(['project_summary.enabled' => false]);
        $this->actingAs($owner);
        Livewire::test(ProjectSummary::class, ['project' => $project])
            ->assertSee('AI project summaries are currently disabled.')->assertSee('Saved')
            ->assertDontSee('Generate again')->call('generate')->assertSee('Saved');
        Queue::assertNotPushed(GenerateProjectSummaryJob::class);
    }

    public function test_unrelated_or_revoked_users_cannot_mount_poll_or_generate(): void
    {
        $project = ProjectFactory::create();
        $this->actingAs(User::factory()->create());
        Livewire::test(ProjectSummary::class, ['project' => $project])->assertForbidden();

        $member = User::factory()->create();
        $project->team->members()->attach($member);
        $this->actingAs($member);
        $poll = Livewire::test(ProjectSummary::class, ['project' => $project]);
        $generate = Livewire::test(ProjectSummary::class, ['project' => $project]);
        $project->team->members()->detach($member);
        $poll->call('refreshSummary')->assertForbidden();
        $generate->call('generate')->assertForbidden();
        Queue::assertNotPushed(GenerateProjectSummaryJob::class);
    }

    public function test_project_id_cannot_be_tampered_with(): void
    {
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $other = ProjectFactory::create();
        $this->actingAs($owner);
        $component = Livewire::test(ProjectSummary::class, ['project' => $project]);

        try {
            $component->set('projectId', $other->id);
            $this->fail('Changing the locked project ID must be rejected.');
        } catch (CannotUpdateLockedPropertyException $exception) {
            $this->assertSame('projectId', $exception->property);
        }
        Queue::assertNotPushed(GenerateProjectSummaryJob::class);
    }
}
