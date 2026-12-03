<?php

namespace App\Actions\Projects\ResearchOverview;

use App\Jobs\Projects\GenerateProjectSummaryJob;
use App\Models\Project;
use App\Models\ProjectSummary;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

class RequestProjectSummaryAction
{
    public function get(User $user, Project $project): ?ProjectSummary
    {
        $project = Project::query()->findOrFail($project->id);
        Gate::forUser($user)->authorize('viewSummary', $project);

        return ProjectSummary::query()->where('project_id', $project->id)->first();
    }

    public function execute(User $user, Project $project): ProjectSummary
    {
        [$summary, $generationId] = DB::transaction(function () use ($user, $project) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            Gate::forUser($user)->authorize('viewSummary', $project);

            $summary = ProjectSummary::query()->where('project_id', $project->id)->first();
            if (!$summary) {
                $summary = ProjectSummary::query()->create(['project_id' => $project->id]);
            }

            $active = in_array($summary->stage, ['queued', 'building', 'generating'], true);
            // A new request can replace abandoned work; its token fences off any late worker.
            $timeout = max(3600, (int) config('project_summary.timeout', 30) * 2 + 300);
            if ($active && $summary->stage_started_at && $summary->stage_started_at->gt(now()->subSeconds($timeout))) {
                return [$summary, null];
            }

            $token = (string) Str::uuid();
            $summary->update([
                'stage' => 'queued', 'error' => null, 'generation_id' => $token,
                'requested_by' => $user->id, 'stage_started_at' => now(),
            ]);

            return [$summary, $token];
        });

        if ($generationId !== null) {
            try {
                GenerateProjectSummaryJob::dispatch($project->id, $user->id, $generationId)->onQueue('globus')->afterCommit();
            } catch (Throwable $exception) {
                ProjectSummary::query()->where('project_id', $project->id)->where('generation_id', $generationId)
                    ->where('stage', 'queued')->update(['stage' => 'failed', 'error' => 'unavailable', 'stage_started_at' => now()]);
                throw $exception;
            }
        }

        return $summary->fresh();
    }
}
