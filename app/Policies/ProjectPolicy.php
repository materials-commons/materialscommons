<?php

namespace App\Policies;

use App\Models\Experiment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Support\Facades\DB;

class ProjectPolicy
{
    use HandlesAuthorization;

    /**
     * Create a new policy instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    public function viewSummary(User $user, Project $project): bool
    {
        if ($project->deleted_at !== null) {
            return false;
        }

        if ($project->owner_id === $user->id) {
            return true;
        }

        if ($project->team_id === null) {
            return false;
        }

        return DB::table('team2member')->where('team_id', $project->team_id)->where('user_id', $user->id)->exists()
            || DB::table('team2admin')->where('team_id', $project->team_id)->where('user_id', $user->id)->exists();
    }

    public function updateUsers(User $user, Project $project)
    {
        if ($project->owner_id === $user->id) {
            return true;
        }

        $project->load('team.admins');

        if ($this->userIsAdminForProject($user, $project)) {
            return true;
        }

        return $this->userIsAdminInTeamThatContainsProject($user->id, $project->team_id);
    }

    public function userIsAdminForProject(User $user, Project $project)
    {
        return $project->team->admins->contains(function ($admin) use ($user) {
            return $user->id === $admin->id;
        });
    }

    private function userIsAdminInTeamThatContainsProject($userId, $teamId)
    {
        $count = DB::table('team2admin')
                   ->where('user_id', $userId)
            ->where('team_id', $teamId)
            ->count();
        return $count !== 0;
    }

    public function canDeleteExperiment(User $user, Project $project, Experiment $experiment)
    {
//        echo "in canDeleteExperiment {$user->id}/{$project->owner_id}/{$experiment->owner_id}\n";
        if ($experiment->owner_id == $user->id) {
            return true;
        }

        if ($project->owner_id == $user->id) {
            return true;
        }

        return false;
    }
}
