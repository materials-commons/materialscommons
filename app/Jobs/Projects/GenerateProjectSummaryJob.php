<?php

namespace App\Jobs\Projects;

use App\Actions\Projects\ResearchOverview\BuildProjectSummaryContextAction;
use App\Models\Project;
use App\Models\ProjectSummary;
use App\Models\User;
use App\Services\ProjectSummaryModelClient;
use App\Services\ProjectSummaryModelException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Gate;
use Throwable;

class GenerateProjectSummaryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $projectId, public int $userId, public string $generationId)
    {
    }

    public function handle(BuildProjectSummaryContextAction $builder, ProjectSummaryModelClient $client): void
    {
        if (!$this->transition('queued', ['stage' => 'building'])) {
            return;
        }

        try {
            $project = Project::query()->find($this->projectId);
            $user = User::query()->find($this->userId);
            if (!$project || !$user || Gate::forUser($user)->denies('viewSummary', $project)) {
                $this->failStage('building', 'unauthorized');
                return;
            }

            $context = $builder->execute($project);
            $snapshot = $context['snapshot'];
            if (blank($snapshot['project']['description']) && collect($snapshot['sections'])->every(fn ($section) => $section['count'] === 0)) {
                $this->failStage('building', 'empty');
                return;
            }

            if (!$this->transition('building', ['stage' => 'generating'])) {
                return;
            }
            $lastProgress = 0;
            $activityAt = null;
            $text = $client->generate($snapshot, function (int $bytes, bool $final = false) use (&$lastProgress, &$activityAt) {
                $now = microtime(true);
                if (!$final) {
                    $activityAt = now();
                }
                if (!$activityAt || (!$final && $lastProgress !== 0 && $now - $lastProgress < 1)) {
                    return;
                }
                $lastProgress = $now;
                ProjectSummary::query()->where('project_id', $this->projectId)
                    ->where('generation_id', $this->generationId)->where('requested_by', $this->userId)
                    ->where('stage', 'generating')->update(['progress_at' => $activityAt, 'progress_bytes' => $bytes]);
            });
            $sources = collect($context)->except('snapshot')->all();
            $sources['records_truncated'] = collect($snapshot['sections'])->contains(fn ($section) => $section['truncated']);
            $this->transition('generating', [
                'stage' => 'completed', 'error' => null, 'summary' => $text,
                'sources' => json_encode($sources, JSON_THROW_ON_ERROR),
                'generated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $error = $exception instanceof ProjectSummaryModelException ? $exception->category : 'unavailable';
            $this->failStage('building', $error);
            $this->failStage('generating', $error);
        }
    }

    public function failed(?Throwable $exception): void
    {
        // A failed duplicate delivery cannot safely identify the worker that owns an active stage.
    }

    private function failStage(string $stage, string $error): void
    {
        $this->transition($stage, ['stage' => 'failed', 'error' => $error]);
    }

    private function transition(string $stage, array $values): bool
    {
        return ProjectSummary::query()->where('project_id', $this->projectId)
            ->where('generation_id', $this->generationId)->where('requested_by', $this->userId)
            ->where('stage', $stage)->update($values + ['stage_started_at' => now()]) === 1;
    }
}
