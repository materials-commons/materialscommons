<?php

namespace Tests\Feature\Http;

use App\Models\Entity;
use App\Models\SavedQuery;
use App\Models\User;
use Facades\Tests\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MqlRunRoutesTest extends TestCase
{
    use RefreshDatabase;

    private function criteria(): array
    {
        return [
            'activities' => ['!Heating'],
            'process_attrs' => [
                ['name' => 'Temperature', 'operator' => '>=', 'value' => '0'],
                ['name' => 'Temperature', 'operator' => '<', 'value' => '100'],
            ],
            'sample_attrs' => [['name' => 'Hardness', 'operator' => '=', 'value' => '5']],
        ];
    }

    private function savedQuery($project, $owner): SavedQuery
    {
        return SavedQuery::create([
            'name' => 'Saved criteria',
            'owner_id' => $owner->id,
            'project_id' => $project->id,
            'query' => $this->criteria(),
        ]);
    }

    public function test_saved_query_must_belong_to_current_project_and_owner(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $project = ProjectFactory::ownedBy($user)->create();
        $otherProject = ProjectFactory::ownedBy($user)->create();
        $otherOwnersQuery = $this->savedQuery($project, $other);
        $otherProjectsQuery = $this->savedQuery($otherProject, $user);
        Http::fake();

        $this->actingAs($user)->get(route('projects.mql.run', [$project, $otherOwnersQuery]))->assertNotFound();
        $this->actingAs($user)->get(route('projects.mql.run', [$project, $otherProjectsQuery]))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_project_access_is_required_even_for_own_saved_query(): void
    {
        $user = User::factory()->create();
        $project = ProjectFactory::ownedBy(User::factory()->create())->create();
        $query = $this->savedQuery($project, $user);
        Http::fake();

        $this->actingAs($user)->get(route('projects.mql.run', [$project, $query]))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_current_run_requires_project_access_and_both_routes_require_authentication(): void
    {
        $user = User::factory()->create();
        $project = ProjectFactory::ownedBy(User::factory()->create())->create();
        $query = $this->savedQuery($project, $user);
        Http::fake();

        $this->get(route('projects.mql.run', [$project, $query]))->assertRedirect(route('login'));
        $this->post(route('projects.entities.mql.run', $project), $this->criteria())->assertRedirect(route('login'));
        $this->actingAs($user)->post(route('projects.entities.mql.run', $project), $this->criteria())->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_saved_run_restores_criteria_and_renders_filtered_results_for_a_project_member(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        ProjectFactory::addMemberToProject($member, $project);
        $query = $this->savedQuery($project, $member);
        $included = Entity::factory()->create(['name' => 'Matching sample', 'project_id' => $project->id, 'owner_id' => $owner->id]);
        Entity::factory()->create(['name' => 'Excluded sample', 'project_id' => $project->id, 'owner_id' => $owner->id]);
        $otherProject = ProjectFactory::ownedBy($owner)->create();
        $foreign = Entity::factory()->create(['name' => 'Foreign sample', 'project_id' => $otherProject->id, 'owner_id' => $owner->id]);
        Http::fake(['*reload-project' => Http::response(), '*execute-query' => Http::response(['samples' => [['id' => $included->id], ['id' => $foreign->id]], 'processes' => []])]);

        $response = $this->actingAs($member)->get(route('projects.mql.run', [$project, $query]));

        $response->assertOk()->assertSee('Matching sample')->assertDontSee('Excluded sample')->assertDontSee('Foreign sample')
            ->assertSee('Current query')->assertSee('Temperature')->assertSee('excluded')->assertSee('Run current query');
        $response->assertSessionHas('_old_input', $this->criteria());
        Http::assertSentCount(2);
    }

    public function test_current_run_restores_criteria_and_renders_filtered_results(): void
    {
        $user = User::factory()->create();
        $project = ProjectFactory::ownedBy($user)->create();
        $included = Entity::factory()->create(['name' => 'Matching sample', 'project_id' => $project->id, 'owner_id' => $user->id]);
        Entity::factory()->create(['name' => 'Excluded sample', 'project_id' => $project->id, 'owner_id' => $user->id]);
        Http::fake(['*reload-project' => Http::response(), '*execute-query' => Http::response(['samples' => [['id' => $included->id]], 'processes' => []])]);
        $input = $this->criteria() + ['category' => 'experimental'];

        $response = $this->actingAs($user)->post(route('projects.entities.mql.run', $project), $input);

        $response->assertOk()->assertSee('Matching sample')->assertDontSee('Excluded sample');
        foreach ($input as $key => $value) {
            $response->assertSessionHas("_old_input.{$key}", $value);
        }
        Http::assertSentCount(2);
    }
}
