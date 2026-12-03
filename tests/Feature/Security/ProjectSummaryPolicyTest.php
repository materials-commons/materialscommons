<?php

namespace Tests\Feature\Security;

use App\Models\Project;
use App\Models\User;
use App\Policies\ProjectPolicy;
use Facades\Tests\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectSummaryPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_summary(): void
    {
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();

        $this->assertTrue((new ProjectPolicy())->viewSummary($owner, $project));
    }

    public function test_team_member_can_view_summary(): void
    {
        $project = ProjectFactory::create();
        $member = User::factory()->create();
        $project->team->members()->attach($member);

        $this->assertTrue((new ProjectPolicy())->viewSummary($member, $project));
    }

    public function test_team_admin_can_view_summary(): void
    {
        $project = ProjectFactory::create();
        $admin = User::factory()->create();
        $project->team->admins()->attach($admin);

        $this->assertTrue((new ProjectPolicy())->viewSummary($admin, $project));
    }

    public function test_unrelated_user_cannot_view_summary(): void
    {
        $project = ProjectFactory::create();
        $user = User::factory()->create();
        $otherProject = ProjectFactory::ownedBy($user)->create();
        $otherProject->team->members()->attach($user);

        $this->assertFalse((new ProjectPolicy())->viewSummary($user, $project));
    }

    public function test_deleted_project_summary_is_denied_even_to_owner_and_team(): void
    {
        $owner = User::factory()->create();
        $project = ProjectFactory::ownedBy($owner)->create();
        $member = User::factory()->create();
        $admin = User::factory()->create();
        $project->team->members()->attach($member);
        $project->team->admins()->attach($admin);
        $project->update(['deleted_at' => now()]);

        $policy = new ProjectPolicy();
        $this->assertFalse($policy->viewSummary($owner, $project));
        $this->assertFalse($policy->viewSummary($member, $project));
        $this->assertFalse($policy->viewSummary($admin, $project));
    }

    public function test_project_without_team_is_visible_only_to_owner(): void
    {
        $owner = User::factory()->create();
        $user = User::factory()->create();
        $project = Project::factory()->create(['owner_id' => $owner->id, 'team_id' => null]);

        $policy = new ProjectPolicy();
        $this->assertTrue($policy->viewSummary($owner, $project));
        $this->assertFalse($policy->viewSummary($user, $project));
    }
}