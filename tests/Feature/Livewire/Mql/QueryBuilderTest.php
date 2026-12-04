<?php

namespace Tests\Feature\Livewire\Mql;

use App\Livewire\Mql\QueryBuilder;
use App\Models\SavedQuery;
use App\Models\User;
use Facades\Tests\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class QueryBuilderTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function saved_queries_refresh_and_are_scoped_to_owner_and_project(): void
    {
        $builder = $this->builder()->set('showBuilder', true)->set('showSavedQueries', true)
            ->assertSee('No saved queries for this project.');
        $user = auth()->user();
        $project = $builder->get('project');
        $otherProject = ProjectFactory::ownedBy($user)->create();
        $otherUser = User::factory()->create();
        $payload = ['activities' => ['Heating'], 'process_attrs' => [], 'sample_attrs' => []];
        SavedQuery::create(['project_id' => $otherProject->id, 'owner_id' => $user->id, 'name' => 'Other project', 'query' => $payload]);
        SavedQuery::create(['project_id' => $project->id, 'owner_id' => $otherUser->id, 'name' => 'Other owner', 'query' => $payload]);

        $builder->call('addActivity')
            ->set('activitySelections.0', ['name' => 'Heating', 'choice' => 'yes'])
            ->set('saveName', 'My saved query')
            ->set('saveDescription', 'A useful description')
            ->call('saveQuery')
            ->assertHasNoErrors()
            ->assertSee('My saved query')
            ->assertSee('A useful description')
            ->assertSee('included')
            ->assertSee('Run saved query')
            ->assertDontSee('Other project')
            ->assertDontSee('Other owner');
    }

    #[Test]
    public function empty_query_cannot_be_saved(): void
    {
        $this->builder()->set('saveName', 'Empty')->call('saveQuery')
            ->assertHasErrors(['saveName']);
        $this->assertSame(0, SavedQuery::count());
    }

    #[Test]
    public function current_query_summary_shows_empty_incomplete_and_selected_criteria(): void
    {
        $this->builder()->set('showBuilder', true)
            ->assertSee('No criteria selected yet.')
            ->assertSee('Run current query')
            ->assertSee('Save current query')
            ->assertDontSeeHtml('id="mql-builder-preview"')
            ->call('addActivity')
            ->call('addCriterion', 'processAttrs')
            ->assertSee('Select a process')
            ->assertSee('(enter value)')
            ->set('activitySelections.0', ['name' => 'Heating', 'choice' => 'no'])
            ->set('processAttrs.0', ['name' => 'Temperature', 'operator' => '>=', 'value' => '0'])
            ->assertSee('excluded')
            ->assertSee('Temperature')
            ->assertSee('0');
    }

    private function builder()
    {
        $user = User::factory()->create();
        $project = ProjectFactory::ownedBy($user)->create();
        $this->actingAs($user);

        return Livewire::test(QueryBuilder::class, [
            'project' => $project,
            'category' => 'experimental',
            'activities' => collect([(object) ['name' => 'Heating']]),
            'processAttributes' => collect([(object) ['name' => 'Temperature']]),
            'sampleAttributes' => collect([(object) ['name' => 'Hardness']]),
            'processAttributeDetails' => collect([(object) ['name' => 'Temperature', 'min' => 0, 'max' => 100, 'count' => 5]]),
        ]);
    }

    #[Test]
    public function criteria_can_be_added_removed_and_saved_in_the_existing_format(): void
    {
        $builder = $this->builder()
            ->set('showBuilder', true)
            ->call('addActivity')
            ->call('addCriterion', 'processAttrs')
            ->call('addCriterion', 'processAttrs')
            ->call('addCriterion', 'sampleAttrs')
            ->set('activitySelections.0', ['name' => 'Heating', 'choice' => 'no'])
            ->set('processAttrs.0', ['name' => 'Temperature', 'operator' => '>=', 'value' => '0'])
            ->set('processAttrs.1', ['name' => 'Temperature', 'operator' => '<', 'value' => '100'])
            ->set('sampleAttrs.0', ['name' => 'Hardness', 'operator' => '=', 'value' => '5'])
            ->assertSee('Available data')
            ->assertSee('Temperature')
            ->assertSee('5 unique values')
            ->assertSee('range: 0–100')
            ->assertSeeHtml('name="process_attrs[0][name]"')
            ->set('saveName', 'My query')
            ->call('saveQuery')
            ->assertHasNoErrors()
            ->assertDispatched('mql-query-saved');

        $this->assertSame([
            'activities' => ['!Heating'],
            'process_attrs' => [
                ['name' => 'Temperature', 'operator' => '>=', 'value' => '0'],
                ['name' => 'Temperature', 'operator' => '<', 'value' => '100'],
            ],
            'sample_attrs' => [['name' => 'Hardness', 'operator' => '=', 'value' => '5']],
        ], SavedQuery::firstOrFail()->query);

        $builder->call('removeCriterion', 'processAttrs', 0)
            ->assertDontSeeHtml('name="process_attrs[0][name]"')
            ->assertSeeHtml('name="process_attrs[1][name]"');
    }

    #[Test]
    public function incomplete_and_invalid_criteria_cannot_be_saved(): void
    {
        $this->builder()
            ->call('addCriterion', 'sampleAttrs')
            ->set('sampleAttrs.0', ['name' => 'Unknown', 'operator' => '=', 'value' => ''])
            ->set('saveName', 'Invalid')
            ->call('saveQuery')
            ->assertHasErrors(['sampleAttrs.0.name', 'sampleAttrs.0.value']);

        $this->assertSame(0, SavedQuery::count());
    }

    #[Test]
    public function previously_submitted_criteria_are_restored_for_editing(): void
    {
        session()->flashInput([
            'activities' => ['!Heating'],
            'process_attrs' => [
                ['name' => 'Temperature', 'operator' => '>=', 'value' => '0'],
                ['name' => 'Temperature', 'operator' => '<', 'value' => '100'],
            ],
        ]);

        $this->builder()->assertSet('activityNames', ['Heating'])->assertSet('showBuilder', true)
            ->assertSet('activitySelections.0', ['name' => 'Heating', 'choice' => 'no'])
            ->assertSet('processAttrs.0.value', '0')
            ->assertSet('processAttrs.1.value', '100');
    }

    #[Test]
    public function processes_and_attribute_details_are_shown_only_when_selected(): void
    {
        $this->builder()->set('showBuilder', true)
            ->assertDontSeeHtml('aria-label="Process name"')
            ->assertDontSee('5 unique values')
            ->call('addActivity')
            ->assertSeeHtml('aria-label="Process name"')
            ->set('activitySelections.0.name', 'Heating')
            ->assertSeeHtml('aria-label="Process match"')
            ->call('removeActivity', 0)
            ->assertDontSeeHtml('aria-label="Process name"')
            ->call('addCriterion', 'processAttrs')
            ->assertDontSee('5 unique values')
            ->set('processAttrs.0.name', 'Temperature')
            ->assertSee('5 unique values')
            ->assertSee('range: 0–100')
            ->call('removeCriterion', 'processAttrs', 0)
            ->assertDontSee('5 unique values');
    }

    #[Test]
    public function attribute_details_can_be_opened_and_closed_independently(): void
    {
        $this->builder()->set('showBuilder', true)
            ->call('addCriterion', 'processAttrs')
            ->set('processAttrs.0.name', 'Temperature')
            ->call('toggleDetails', 'processAttrs', 0)
            ->assertSee('Showing 0 of 0 unique values')
            ->call('addCriterion', 'sampleAttrs')
            ->set('sampleAttrs.0.name', 'Hardness')
            ->call('toggleDetails', 'sampleAttrs', 0)
            ->assertSeeHtml('id="mql-details-process-0"')
            ->assertSeeHtml('id="mql-details-sample-0"')
            ->call('toggleDetails', 'processAttrs', 0)
            ->assertDontSeeHtml('id="mql-details-process-0"')
            ->assertSeeHtml('id="mql-details-sample-0"')
            ->set('sampleAttrs.0.name', '')
            ->assertDontSeeHtml('id="mql-details-sample-0"');
    }
}