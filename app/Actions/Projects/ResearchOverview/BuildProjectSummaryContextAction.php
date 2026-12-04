<?php

namespace App\Actions\Projects\ResearchOverview;

use App\Models\Activity;
use App\Models\Dataset;
use App\Models\Entity;
use App\Models\Experiment;
use App\Models\File;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;

class BuildProjectSummaryContextAction
{
    private const RECORD_LIMIT = 8;
    private const TEXT_LIMIT = 500;
    private const BATCH_SIZE = 500;

    /** The caller must authorize access to the project before calling this action. */
    public function execute(Project $project): array
    {
        $project = Project::query()->whereNull('deleted_at')->findOrFail($project->id, ['id', 'name', 'description']);
        $textTruncated = false;

        $queries = [
            'studies' => [Experiment::query()->where('project_id', $project->id), ['id', 'name', 'description', 'summary']],
            'datasets' => [Dataset::query()->where('project_id', $project->id), ['id', 'name', 'description', 'summary']],
            'samples' => [Entity::query()->where('project_id', $project->id)->whereNull('dataset_id')->where('category', 'experimental'), ['id', 'name', 'description', 'summary', 'category']],
            'other_entities' => [Entity::query()->where('project_id', $project->id)->whereNull('dataset_id')->where(fn ($query) => $query->whereNull('category')->orWhere('category', '<>', 'experimental')), ['id', 'name', 'description', 'summary', 'category']],
            'processes' => [Activity::query()->where('project_id', $project->id)->whereNull('dataset_id')->where('name', '<>', 'Create Samples'), ['id', 'name', 'description', 'summary', 'category', 'atype']],
            'files' => [File::query()->currentProjectFiles($project->id)->where('mime_type', '<>', 'directory'), ['id', 'name', 'path', 'mime_type', 'size', 'directory_id']],
            'directories' => [File::query()->currentProjectFiles($project->id)->where('mime_type', 'directory')->where(fn ($query) => $query->whereNull('path')->orWhere('path', '<>', '/')), ['id', 'name', 'path']],
        ];

        $sections = [];
        foreach ($queries as $name => [$query, $fields]) {
            $sections[$name] = $this->section($query, $fields, $textTruncated);
        }

        $directoryIds = array_filter(array_column($sections['files']['examples'], 'directory_id'));
        $paths = $directoryIds ? File::query()->currentProjectFiles($project->id)->where('mime_type', 'directory')
            ->whereIn('id', $directoryIds)->pluck('path', 'id') : collect();
        foreach ($sections['files']['examples'] as &$file) {
            $directoryPath = $paths->get($file['directory_id']);
            $file['project_path'] = $directoryPath !== null && $file['name'] !== null
                ? $this->limitText(rtrim($directoryPath, '/').'/'.$file['name'], $textTruncated) : null;
            unset($file['directory_id']);
        }
        unset($file);

        $navigation = [];
        foreach (['studies', 'datasets', 'samples', 'processes', 'files'] as $tab) {
            $navigation[$tab] = route('projects.research-overview', ['project' => $project->id, 'researchTab' => $tab], false);
        }
        $navigation['directories'] = $navigation['files'];

        return [
            'snapshot' => [
                'project' => [
                    'id' => $project->id,
                    'name' => $this->limitText($project->name, $textTruncated),
                    'description' => $this->limitText($project->description, $textTruncated),
                ],
                'sections' => $sections,
                'text_truncated' => $textTruncated,
            ],
            'navigation' => $navigation,
            'limits' => ['records_per_section' => self::RECORD_LIMIT, 'characters_per_field' => self::TEXT_LIMIT],
            'text_truncated' => $textTruncated,
        ];
    }

    private function section(Builder $query, array $fields, bool &$textTruncated): array
    {
        $count = 0;
        $candidates = [];
        $nullsFirst = $query->getModel()->getConnection()->getDriverName() === 'pgsql';
        (clone $query)->select(['id', 'updated_at'])->chunkById(self::BATCH_SIZE, function ($records) use (&$count, &$candidates, $nullsFirst) {
            foreach ($records as $record) {
                $count++;
                $candidates[] = ['id' => $record->id, 'updated_at' => $record->getRawOriginal('updated_at')];
                usort($candidates, function ($a, $b) use ($nullsFirst) {
                    if (($a['updated_at'] === null) !== ($b['updated_at'] === null)) {
                        return ($a['updated_at'] === null ? -1 : 1) * ($nullsFirst ? 1 : -1);
                    }
                    return ($b['updated_at'] <=> $a['updated_at']) ?: ($b['id'] <=> $a['id']);
                });
                if (count($candidates) > self::RECORD_LIMIT) {
                    array_pop($candidates);
                }
            }
        });

        $ids = array_column($candidates, 'id');
        $records = $ids ? (clone $query)->whereIn('id', $ids)->get($fields)->keyBy('id') : collect();

        $examples = [];
        foreach ($ids as $id) {
            $record = $records->get($id);
            if (!$record) {
                continue;
            }
            $example = [];
            foreach ($fields as $field) {
                $value = $record->getAttribute($field);
                $example[$field] = is_string($value) ? $this->limitText($value, $textTruncated) : $value;
            }
            $examples[] = $example;
        }

        return ['count' => $count, 'examples' => $examples, 'truncated' => $count > count($examples)];
    }

    private function limitText(?string $value, bool &$truncated): ?string
    {
        if ($value !== null && mb_strlen($value) > self::TEXT_LIMIT) {
            $truncated = true;
            return mb_substr($value, 0, self::TEXT_LIMIT);
        }

        return $value;
    }
}
