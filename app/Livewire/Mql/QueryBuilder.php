<?php

namespace App\Livewire\Mql;

use App\Models\Project;
use App\Models\SavedQuery;
use App\Services\AuthService;
use App\Traits\Attributes\AttributeDetails;
use App\Traits\Mql\MqlQueryBuilder;
use Illuminate\Validation\Rule;
use Livewire\Component;

class QueryBuilder extends Component
{
    use MqlQueryBuilder;
    use AttributeDetails {
        getAttributeActivityNames as protected;
        getProcessAttributeDetails as protected;
        getAttributeEntityNames as protected;
        getSampleAttributeDetails as protected;
    }

    public Project $project;
    public string $category;
    public array $activityNames = [];
    public array $processNames = [];
    public array $sampleNames = [];
    public array $processDetails = [];
    public array $sampleDetails = [];
    public array $activitySelections = [];
    public array $processAttrs = [];
    public array $sampleAttrs = [];
    public array $openDetails = [];
    public bool $showBuilder = false;
    public bool $showSavedQueries = false;
    public string $saveName = '';
    public string $saveDescription = '';

    public function mount(Project $project, string $category, $activities, $processAttributes, $sampleAttributes, $processAttributeDetails = [], $sampleAttributeDetails = []): void
    {
        abort_unless(AuthService::userCanAccessProjectId(auth()->user(), $project->id), 404, 'No such project');
        $this->project = $project;
        $this->category = $category;
        $this->activityNames = collect($activities)->pluck('name')->filter()->values()->all();
        $this->processNames = collect($processAttributes)->pluck('name')->filter()->values()->all();
        $this->sampleNames = collect($sampleAttributes)->pluck('name')->filter()->values()->all();
        $this->processDetails = collect($processAttributeDetails)->mapWithKeys(fn ($item) => [$item->name => (array) $item])->all();
        $this->sampleDetails = collect($sampleAttributeDetails)->mapWithKeys(fn ($item) => [$item->name => (array) $item])->all();
        $oldActivities = session()->getOldInput('activities', []);
        foreach ($oldActivities as $activity) {
            $name = str_starts_with($activity, '!') ? substr($activity, 1) : $activity;
            if ($name !== '' && !in_array($name, $this->activityNames, true)) {
                $this->activityNames[] = $name;
            }
        }
        foreach ($oldActivities as $activity) {
            $excluded = str_starts_with($activity, '!');
            $this->activitySelections[] = ['name' => $excluded ? substr($activity, 1) : $activity, 'choice' => $excluded ? 'no' : 'yes'];
        }
        $this->processAttrs = $this->restoreAttributes(session()->getOldInput('process_attrs', []));
        $this->sampleAttrs = $this->restoreAttributes(session()->getOldInput('sample_attrs', []));
        $this->showBuilder = session()->hasOldInput('activities') || session()->hasOldInput('process_attrs') || session()->hasOldInput('sample_attrs');
    }

    private function restoreAttributes(array $old): array
    {
        return collect($old)->map(fn ($entry) => [
            'name' => $entry['name'] ?? '', 'operator' => $entry['operator'] ?? '', 'value' => $entry['value'] ?? '',
        ])->values()->all();
    }

    public function addActivity(): void
    {
        $this->activitySelections[] = ['name' => '', 'choice' => ''];
    }

    public function removeActivity(int $index): void
    {
        unset($this->activitySelections[$index]);
    }

    public function addCriterion(string $group): void
    {
        abort_unless(in_array($group, ['processAttrs', 'sampleAttrs'], true), 400);
        $this->{$group}[] = ['name' => '', 'operator' => '', 'value' => ''];
    }

    public function removeCriterion(string $group, int $index): void
    {
        abort_unless(in_array($group, ['processAttrs', 'sampleAttrs'], true), 400);
        unset($this->{$group}[$index]);
        unset($this->openDetails[$group][$index]);
    }

    public function toggleDetails(string $group, int $index): void
    {
        abort_unless(in_array($group, ['processAttrs', 'sampleAttrs'], true), 400);
        $name = $this->{$group}[$index]['name'] ?? '';
        abort_if($name === '', 400);
        if (($this->openDetails[$group][$index] ?? null) === $name) {
            unset($this->openDetails[$group][$index]);
        } else {
            $this->openDetails[$group][$index] = $name;
        }
    }

    public function updated($property): void
    {
        if (preg_match('/^(processAttrs|sampleAttrs)\.(\d+)\.name$/', $property, $matches)) {
            unset($this->openDetails[$matches[1]][$matches[2]]);
        }
    }

    public function attributeDetails(string $group, string $name): array
    {
        abort_unless(in_array($group, ['processAttrs', 'sampleAttrs'], true), 400);
        abort_unless(AuthService::userCanAccessProjectId(auth()->user(), $this->project->id), 404, 'No such project');
        return $group === 'processAttrs'
            ? ['details' => $this->getProcessAttributeDetails($this->project->id, $name), 'activities' => $this->getAttributeActivityNames($this->project->id, $name), 'entities' => null]
            : ['details' => $this->getSampleAttributeDetails($this->project->id, $name), 'activities' => null, 'entities' => $this->getAttributeEntityNames($this->project->id, $name)];
    }

    public function saveQuery(): void
    {
        abort_unless(AuthService::userCanAccessProjectId(auth()->user(), $this->project->id), 404, 'No such project');
        $this->validate([
            'saveName' => 'required|string|max:32',
            'saveDescription' => 'nullable|string|max:2048',
            'activitySelections.*.name' => ['required', Rule::in($this->activityNames)],
            'activitySelections.*.choice' => 'required|in:yes,no',
            'processAttrs.*.name' => ['required', Rule::in($this->processNames)],
            'sampleAttrs.*.name' => ['required', Rule::in($this->sampleNames)],
            'processAttrs.*.operator' => 'required|in:=,>,>=,<,<=,<>',
            'sampleAttrs.*.operator' => 'required|in:=,>,>=,<,<=,<>',
            'processAttrs.*.value' => 'required',
            'sampleAttrs.*.value' => 'required',
        ]);
        $selection = $this->selection();
        if ($this->buildMqlQueryText($selection) === '') {
            $this->addError('saveName', 'Add at least one criterion before saving.');
            return;
        }
        SavedQuery::create(['project_id' => $this->project->id, 'owner_id' => auth()->id(),
            'name' => $this->saveName, 'description' => $this->saveDescription, 'query' => $selection]);
        $this->reset('saveName', 'saveDescription');
        $this->showSavedQueries = true;
        session()->flash('mql-query-saved', 'Query saved.');
        $this->dispatch('mql-query-saved');
    }

    private function selection(): array
    {
        $activities = [];
        foreach ($this->activitySelections as $entry) {
            $name = $entry['name'] ?? '';
            if (!in_array($name, $this->activityNames, true)) {
                continue;
            }
            if (($entry['choice'] ?? '') === 'yes') {
                $activities[] = $name;
            } elseif (($entry['choice'] ?? '') === 'no') {
                $activities[] = '!'.$name;
            }
        }
        return [
            'activities' => $activities,
            'process_attrs' => $this->selectedAttributes($this->processNames, $this->processAttrs),
            'sample_attrs' => $this->selectedAttributes($this->sampleNames, $this->sampleAttrs),
        ];
    }

    private function selectedAttributes(array $names, array $attributes): array
    {
        $selected = [];
        foreach ($attributes as $entry) {
            if (in_array($entry['name'] ?? '', $names, true) && in_array($entry['operator'] ?? '', ['=', '>', '>=', '<', '<=', '<>'], true) && filled($entry['value'] ?? null)) {
                $selected[] = ['name' => $entry['name'], 'operator' => $entry['operator'], 'value' => $entry['value']];
            }
        }
        return $selected;
    }

    public function render()
    {
        $selection = $this->selection();
        return view('livewire.mql.query-builder', [
            'selection' => $selection,
            'query' => $this->buildMqlQueryText($selection),
            'queries' => SavedQuery::where('owner_id', auth()->id())->where('project_id', $this->project->id)->get(),
        ]);
    }
}
