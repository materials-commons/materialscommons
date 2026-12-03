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
    public bool $stale = false;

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
        $project = $this->authorizedProject();
        if (config('project_summary.enabled') !== true) {
            return;
        }

        $action = app(RequestProjectSummaryAction::class);
        try {
            $this->setSummary($action->execute(auth()->user(), $project));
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
        $timeout = max(3600, (int) config('project_summary.timeout', 30) * 2 + 300);
        $this->stale = $saved && in_array($saved->stage, ['queued', 'building', 'generating'], true)
            && (!$saved->stage_started_at || $saved->stage_started_at->lte(now()->subSeconds($timeout)));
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
            'active' => !$this->stale && in_array($this->stage, ['queued', 'building', 'generating'], true),
        ]);
    }
}
