<?php

namespace App\Livewire\Projects\ResearchOverview;

use App\Actions\Projects\ResearchOverview\RequestProjectSummaryAction;
use App\Models\Project;
use App\Models\ProjectSummary as SavedProjectSummary;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class ProjectSummary extends Component
{
    #[Locked]
    public int $projectId;

    #[Locked]
    public ?string $summary = null;

    #[Locked]
    public ?string $error = null;

    #[Locked]
    public string $stage = 'idle';

    #[Locked]
    public bool $truncated = false;

    #[Locked]
    public ?string $stageStartedAt = null;

    #[Locked]
    public ?string $progressAt = null;

    #[Locked]
    public int $progressBytes = 0;

    public function mount(Project $project): void
    {
        $this->projectId = $project->id;
        $this->refreshSummary();
    }

    public function refreshSummary(): void
    {
        $project = $this->authorizedProject();
        $this->setSummary(app(RequestProjectSummaryAction::class)->get(auth()->user(), $project));
    }

    public function generate(): void
    {
        $this->requestSummary(false);
    }

    public function retry(): void
    {
        $this->requestSummary(true);
    }

    private function requestSummary(bool $retry): void
    {
        $project = $this->authorizedProject();
        if (config('project_summary.enabled') !== true) {
            return;
        }

        $action = app(RequestProjectSummaryAction::class);
        try {
            $this->setSummary($retry ? $action->retry(auth()->user(), $project) : $action->execute(auth()->user(), $project));
        } catch (Throwable $exception) {
            $saved = $action->get(auth()->user(), $project);
            if (!$saved || $saved->stage !== 'failed' || $saved->error !== 'unavailable') {
                throw $exception;
            }
            $this->setSummary($saved);
        }
    }

    private function setSummary(?SavedProjectSummary $saved): void
    {
        $this->summary = $saved?->summary;
        $this->stage = $saved?->stage ?? 'idle';
        $this->error = $saved?->error;
        $this->truncated = (bool) (($saved?->sources['text_truncated'] ?? false) || ($saved?->sources['records_truncated'] ?? false));
        $this->stageStartedAt = $saved?->stage_started_at?->toIso8601String();
        $this->progressAt = $saved?->progress_at?->toIso8601String();
        $this->progressBytes = $saved?->progress_bytes ?? 0;
    }

    private function authorizedProject(): Project
    {
        $project = Project::query()->whereNull('deleted_at')->findOrFail($this->projectId);
        Gate::authorize('viewSummary', $project);

        return $project;
    }

    public function render(): View
    {
        $project = $this->authorizedProject();
        $navigation = [];
        foreach (['studies', 'datasets', 'samples', 'processes', 'files'] as $tab) {
            $navigation[$tab] = route('projects.research-overview', ['project' => $project->id, 'researchTab' => $tab], false);
        }

        return view('livewire.projects.research-overview.project-summary', [
            'navigation' => $navigation,
            'enabled' => config('project_summary.enabled') === true,
            'active' => in_array($this->stage, ['queued', 'building', 'generating'], true),
        ]);
    }
}
