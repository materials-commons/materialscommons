<?php

namespace Tests\Feature\Actions\Projects;

use App\Actions\Projects\ResearchOverview\BuildProjectSummaryContextAction;
use App\Models\Activity;
use App\Models\Dataset;
use App\Models\Entity;
use App\Models\Experiment;
use App\Models\File;
use App\Models\Project;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectSummaryContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_snapshot_and_navigation(): void
    {
        $project = Project::factory()->create();
        $result = (new BuildProjectSummaryContextAction())->execute($project);

        $this->assertSame($project->id, $result['snapshot']['project']['id']);
        $this->assertSame(['records_per_section' => 8, 'characters_per_field' => 500], $result['limits']);
        $this->assertFalse($result['text_truncated']);
        foreach (['studies', 'datasets', 'samples', 'other_entities', 'processes', 'files', 'directories'] as $section) {
            $this->assertSame(['count' => 0, 'examples' => [], 'truncated' => false], $result['snapshot']['sections'][$section]);
        }
        foreach (['studies', 'datasets', 'samples', 'processes', 'files'] as $tab) {
            $this->assertSame(route('projects.research-overview', ['project' => $project->id, 'researchTab' => $tab], false), $result['navigation'][$tab]);
        }
        $this->assertSame($result['navigation']['files'], $result['navigation']['directories']);
    }

    public function test_limits_text_and_orders_examples_deterministically(): void
    {
        $project = Project::factory()->create(['description' => str_repeat('é', 501)]);
        $studies = Experiment::factory()->count(10)->create([
            'project_id' => $project->id,
            'description' => str_repeat('x', 501),
            'updated_at' => '2024-01-01 00:00:00',
        ]);

        $result = (new BuildProjectSummaryContextAction())->execute($project);
        $section = $result['snapshot']['sections']['studies'];

        $this->assertSame(10, $section['count']);
        $this->assertTrue($section['truncated']);
        $this->assertCount(8, $section['examples']);
        $this->assertSame($studies->pluck('id')->sortDesc()->take(8)->values()->all(), array_column($section['examples'], 'id'));
        $this->assertSame(str_repeat('x', 500), $section['examples'][0]['description']);
        $this->assertSame(str_repeat('é', 500), $result['snapshot']['project']['description']);
        $this->assertTrue($result['text_truncated']);
    }

    public function test_scans_multiple_bounded_pages_and_matches_database_ordering(): void
    {
        $project = Project::factory()->create();
        $studies = Experiment::factory()->count(1001)->create([
            'project_id' => $project->id,
            'updated_at' => '2024-01-01 00:00:00',
        ]);
        DB::table('experiments')->whereIn('id', $studies->take(3)->pluck('id'))->update(['updated_at' => null]);
        DB::table('experiments')->where('id', $studies[500]->id)->update(['updated_at' => '2025-01-01 00:00:00']);
        $expected = Experiment::query()->where('project_id', $project->id)->orderByDesc('updated_at')->orderByDesc('id')->limit(8)->pluck('id')->all();

        $queries = [];
        DB::listen(function ($event) use (&$queries) { $queries[] = strtolower($event->sql); });
        $section = (new BuildProjectSummaryContextAction())->execute($project)['snapshot']['sections']['studies'];

        $this->assertSame(1001, $section['count']);
        $this->assertTrue($section['truncated']);
        $this->assertSame($expected, array_column($section['examples'], 'id'));
        $scans = array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'from "experiments"') && str_contains($sql, 'limit 500')));
        $this->assertCount(3, $scans);
        $this->assertStringContainsString('"id" >', $scans[1]);
        $this->assertStringNotContainsString('count(', implode(' ', $queries));
    }

    public function test_scopes_records_to_project_and_excludes_dataset_copies_and_inactive_files(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $dataset = Dataset::factory()->create(['project_id' => $project->id]);
        $study = Experiment::factory()->create(['project_id' => $project->id]);
        $sample = Entity::factory()->create(['project_id' => $project->id]);
        $process = Activity::factory()->create(['project_id' => $project->id, 'name' => 'Real process']);
        $file = File::factory()->create(['project_id' => $project->id, 'path' => '/visible.txt', 'mime_type' => 'text/plain', 'summary' => 'secret file content']);
        $directory = File::factory()->create(['project_id' => $project->id, 'path' => null, 'mime_type' => 'directory']);

        Experiment::factory()->create(['project_id' => $other->id]);
        Dataset::factory()->create(['project_id' => $other->id]);
        Entity::factory()->create(['project_id' => $other->id]);
        Activity::factory()->create(['project_id' => $other->id]);
        File::factory()->create(['project_id' => $other->id, 'path' => '/other.txt', 'mime_type' => 'text/plain']);
        File::factory()->create(['project_id' => $other->id, 'path' => '/other-dir', 'mime_type' => 'directory']);
        Entity::factory()->create(['project_id' => $project->id, 'dataset_id' => $dataset->id]);
        Entity::factory()->create(['project_id' => $project->id, 'category' => 'computational']);
        Activity::factory()->create(['project_id' => $project->id, 'dataset_id' => $dataset->id]);
        Activity::factory()->create(['project_id' => $project->id, 'name' => 'Create Samples']);
        File::factory()->create(['project_id' => $project->id, 'path' => '/deleted', 'deleted_at' => now(), 'mime_type' => 'text/plain']);
        File::factory()->create(['project_id' => $project->id, 'path' => '/old', 'current' => false, 'mime_type' => 'text/plain']);
        File::factory()->create(['project_id' => $project->id, 'path' => '/copy', 'dataset_id' => $dataset->id, 'mime_type' => 'text/plain']);
        File::factory()->create(['project_id' => $project->id, 'path' => '/', 'mime_type' => 'directory']);
        File::factory()->create(['project_id' => $project->id, 'path' => '/deleted-dir', 'deleted_at' => now(), 'mime_type' => 'directory']);
        File::factory()->create(['project_id' => $project->id, 'path' => '/old-dir', 'current' => false, 'mime_type' => 'directory']);
        File::factory()->create(['project_id' => $project->id, 'path' => '/copy-dir', 'dataset_id' => $dataset->id, 'mime_type' => 'directory']);

        $result = (new BuildProjectSummaryContextAction())->execute($project);
        foreach (['studies' => $study, 'datasets' => $dataset, 'samples' => $sample, 'processes' => $process, 'files' => $file, 'directories' => $directory] as $name => $record) {
            $section = $result['snapshot']['sections'][$name];
            $this->assertSame(1, $section['count'], $name);
            $this->assertFalse($section['truncated'], $name);
            $this->assertSame([$record->id], array_column($section['examples'], 'id'), $name);
        }
        $this->assertArrayNotHasKey('summary', $result['snapshot']['sections']['files']['examples'][0]);
        $this->assertStringNotContainsString('secret file content', json_encode($result));
    }

    public function test_deleted_project_cannot_be_snapshotted(): void
    {
        $project = Project::factory()->create();
        $project->update(['deleted_at' => now()]);

        $this->expectException(ModelNotFoundException::class);
        (new BuildProjectSummaryContextAction())->execute($project);
    }

    public function test_includes_research_names_and_scoped_file_locations(): void
    {
        $project = Project::factory()->create(['name' => 'Alloy research', 'description' => 'Investigate fatigue']);
        $other = Project::factory()->create();
        Experiment::factory()->create(['project_id' => $project->id, 'name' => 'Microscopy study', 'description' => 'Inspect cracks']);
        Entity::factory()->create(['project_id' => $project->id, 'category' => 'experimental', 'name' => 'Specimen A']);
        Entity::factory()->create(['project_id' => $project->id, 'category' => 'computational', 'name' => 'Simulation A']);
        Entity::factory()->create(['project_id' => $other->id, 'category' => 'computational', 'name' => 'Private simulation']);
        $directory = File::factory()->create(['project_id' => $project->id, 'mime_type' => 'directory', 'path' => '/images']);
        $foreign = File::factory()->create(['project_id' => $other->id, 'mime_type' => 'directory', 'path' => '/private']);
        File::factory()->create(['project_id' => $project->id, 'directory_id' => $directory->id, 'name' => 'crack.png', 'mime_type' => 'image/png']);
        File::factory()->create(['project_id' => $project->id, 'directory_id' => $foreign->id, 'name' => 'unknown.txt', 'mime_type' => 'text/plain']);

        $snapshot = (new BuildProjectSummaryContextAction())->execute($project)['snapshot'];
        $this->assertSame('Alloy research', $snapshot['project']['name']);
        $this->assertSame('Microscopy study', $snapshot['sections']['studies']['examples'][0]['name']);
        $this->assertSame('Specimen A', $snapshot['sections']['samples']['examples'][0]['name']);
        $this->assertSame('Simulation A', $snapshot['sections']['other_entities']['examples'][0]['name']);
        $files = collect($snapshot['sections']['files']['examples'])->keyBy('name');
        $this->assertSame('/images/crack.png', $files['crack.png']['project_path']);
        $this->assertNull($files['unknown.txt']['project_path']);
        $this->assertStringNotContainsString('Private simulation', json_encode($snapshot));
        $this->assertFalse($snapshot['text_truncated']);
    }

    public function test_file_scopes_and_metadata_fetch_remain_bounded_across_pages(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $dataset = Dataset::factory()->create(['project_id' => $project->id]);
        File::factory()->count(501)->create(['project_id' => $project->id, 'mime_type' => 'text/plain', 'summary' => 'secret content']);
        File::factory()->create(['project_id' => $other->id, 'mime_type' => 'text/plain']);
        File::factory()->create(['project_id' => $project->id, 'mime_type' => 'text/plain', 'deleted_at' => now()]);
        File::factory()->create(['project_id' => $project->id, 'mime_type' => 'text/plain', 'current' => false]);
        File::factory()->create(['project_id' => $project->id, 'mime_type' => 'text/plain', 'dataset_id' => $dataset->id]);
        File::factory()->create(['project_id' => $project->id, 'mime_type' => 'directory', 'path' => '/']);

        $queries = [];
        DB::listen(function ($event) use (&$queries) { $queries[] = strtolower($event->sql); });
        $result = (new BuildProjectSummaryContextAction())->execute($project);
        $this->assertSame(501, $result['snapshot']['sections']['files']['count']);
        $this->assertCount(8, $result['snapshot']['sections']['files']['examples']);
        $this->assertSame(0, $result['snapshot']['sections']['directories']['count']);
        $this->assertStringNotContainsString('secret content', json_encode($result));
        $scans = array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'from "files"') && str_contains($sql, 'limit 500')));
        $this->assertGreaterThanOrEqual(3, count($scans));
        $this->assertStringContainsString('"id" >', $scans[1]);
        $fetches = array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'from "files"') && str_contains($sql, '"id" in (')));
        $this->assertCount(1, $fetches);
        $this->assertMatchesRegularExpression('/"id" in \((?:\?,\s*){7}\?\)/', $fetches[0]);
        $this->assertStringNotContainsString('"summary"', $fetches[0]);
    }
}
