<?php

namespace Tests\Feature\Jobs;

use App\Actions\Projects\ResearchOverview\BuildProjectSummaryContextAction;
use App\Actions\Projects\ResearchOverview\RequestProjectSummaryAction;
use App\Jobs\Projects\GenerateProjectSummaryJob;
use App\Models\ProjectSummary;
use App\Models\User;
use App\Services\ProjectSummaryModelClient;
use App\Services\ProjectSummaryModelException;
use Facades\Tests\Factories\ProjectFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProjectSummaryGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_authorizes_and_deduplicates(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $action = app(RequestProjectSummaryAction::class);

        $first = $action->execute($owner, $project);
        $second = $action->execute($owner, $project);
        $this->assertSame('queued', $first->stage);
        $this->assertSame($first->generation_id, $second->generation_id);
        Queue::assertPushed(GenerateProjectSummaryJob::class, 1);

        try {
            $action->execute(User::factory()->create(), $project);
            $this->fail('Unauthorized request was accepted');
        } catch (AuthorizationException $exception) {
            $this->assertSame($first->generation_id, $action->get($owner, $project)->generation_id);
        }
        try {
            $action->retry(User::factory()->create(), $project);
            $this->fail('Unauthorized retry was accepted');
        } catch (AuthorizationException $exception) {
            $this->assertSame($first->generation_id, $action->get($owner, $project)->generation_id);
        }
    }

    public function test_success_persists_trusted_sources_and_duplicate_delivery_does_not_run(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $project->update(['description' => 'Research']);
        $summary = app(RequestProjectSummaryAction::class)->execute($owner, $project);
        $job = new GenerateProjectSummaryJob($project->id, $owner->id, $summary->generation_id);
        $client = $this->mock(ProjectSummaryModelClient::class);
        $client->shouldReceive('generate')->once()->andReturnUsing(function ($snapshot, $progress) use ($summary) {
            $this->assertSame('generating', $summary->fresh()->stage);
            (new GenerateProjectSummaryJob($summary->project_id, $summary->requested_by, $summary->generation_id))->failed(null);
            $this->assertSame('generating', $summary->fresh()->stage);
            $progress(18, false);
            $this->assertSame(18, $summary->fresh()->progress_bytes);
            $this->assertNotNull($summary->fresh()->progress_at);
            return 'Generated overview';
        });

        $job->handle(app(BuildProjectSummaryContextAction::class), $client);
        $job->handle(app(BuildProjectSummaryContextAction::class), $client);
        $summary->refresh();
        $this->assertSame('completed', $summary->stage);
        $this->assertSame('Generated overview', $summary->summary);
        $this->assertNotNull($summary->generated_at);
        $this->assertArrayHasKey('navigation', $summary->sources);
        $this->assertArrayNotHasKey('snapshot', $summary->sources);
    }

    public function test_failure_retains_last_success_and_revoked_member_is_rechecked(): void
    {
        Queue::fake();
        $project = ProjectFactory::create();
        $project->update(['description' => 'Research']);
        $member = User::factory()->create();
        $project->team->members()->attach($member);
        $action = app(RequestProjectSummaryAction::class);
        $summary = $action->execute($member, $project);
        $summary->update(['summary' => 'Old', 'sources' => ['navigation' => ['files' => '/files']], 'generated_at' => now()->subDay()]);
        $project->team->members()->detach($member);
        $client = $this->mock(ProjectSummaryModelClient::class);
        $client->shouldNotReceive('generate');
        (new GenerateProjectSummaryJob($project->id, $member->id, $summary->generation_id))
            ->handle(app(BuildProjectSummaryContextAction::class), $client);
        $summary->refresh();
        $this->assertSame('failed', $summary->stage);
        $this->assertSame('unauthorized', $summary->error);
        $this->assertSame('Old', $summary->summary);
        $this->assertSame('/files', $summary->sources['navigation']['files']);
        $this->assertNotNull($summary->generated_at);
    }

    public function test_model_failure_keeps_previous_success(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $project->update(['description' => 'Research']);
        $summary = app(RequestProjectSummaryAction::class)->execute($owner, $project);
        $summary->update(['summary' => 'Old']);
        $client = $this->mock(ProjectSummaryModelClient::class);
        $client->shouldReceive('generate')->once()->andThrow(new ProjectSummaryModelException('timeout'));
        (new GenerateProjectSummaryJob($project->id, $owner->id, $summary->generation_id))
            ->handle(app(BuildProjectSummaryContextAction::class), $client);
        $this->assertSame('timeout', $summary->fresh()->error);
        $this->assertSame('Old', $summary->fresh()->summary);
    }

    public function test_only_explicit_retry_replaces_active_generation_and_fences_old_result(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $project->update(['description' => 'Research']);
        $action = app(RequestProjectSummaryAction::class);
        $old = $action->execute($owner, $project);
        $oldToken = $old->generation_id;
        $client = $this->mock(ProjectSummaryModelClient::class);
        $client->shouldReceive('generate')->once()->andReturnUsing(function ($snapshot, $progress) use ($action, $owner, $project, $oldToken) {
            ProjectSummary::query()->where('project_id', $project->id)->update(['stage_started_at' => now()->subYears(2)]);
            $this->assertSame($oldToken, $action->execute($owner, $project)->generation_id);
            $action->retry($owner, $project);
            $progress(5, false);
            return 'Stale';
        });
        (new GenerateProjectSummaryJob($project->id, $owner->id, $oldToken))
            ->handle(app(BuildProjectSummaryContextAction::class), $client);
        $new = $action->get($owner, $project);
        $this->assertNotSame($oldToken, $new->generation_id);
        $this->assertSame('queued', $new->stage);
        $this->assertNull($new->summary);
        $this->assertSame(0, $new->progress_bytes);
        $this->assertNull($new->progress_at);
        (new GenerateProjectSummaryJob($project->id, $owner->id, $oldToken))->failed(null);
        $this->assertSame('queued', $new->fresh()->stage);
        Queue::assertPushed(GenerateProjectSummaryJob::class, 2);
    }

    public function test_empty_project_and_worker_failure_preserve_previous_summary(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $project->update(['description' => null]);
        $action = app(RequestProjectSummaryAction::class);
        $summary = $action->execute($owner, $project);
        $summary->update(['summary' => 'Old']);
        $client = $this->mock(ProjectSummaryModelClient::class);
        $client->shouldNotReceive('generate');
        (new GenerateProjectSummaryJob($project->id, $owner->id, $summary->generation_id))
            ->handle(app(BuildProjectSummaryContextAction::class), $client);
        $this->assertSame('empty', $summary->fresh()->error);
        $this->assertSame('Old', $summary->fresh()->summary);

        $retry = $action->execute($owner, $project);
        (new GenerateProjectSummaryJob($project->id, $owner->id, $retry->generation_id))->failed(null);
        $this->assertSame('queued', $retry->fresh()->stage);
        $this->assertSame('Old', $retry->fresh()->summary);
    }

    public function test_read_requires_current_project_access(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $action = app(RequestProjectSummaryAction::class);
        $action->execute($owner, $project);

        $this->expectException(AuthorizationException::class);
        $action->get(User::factory()->create(), $project);
    }
}