<?php

namespace Tests\Feature\Console\Fix;

use App\Models\User;
use App\Models\UserApiToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserApiTokenFileCommandsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function export_command_writes_user_ids_and_tokens_to_a_private_csv(): void
    {
        $user = User::factory()->create(['api_token' => 'legacy-token']);
        $path = $this->temporaryPath();

        try {
            $this->assertSame(0, Artisan::call('mc-fix:export-user-api-tokens', ['path' => $path]));

            $rows = array_map('str_getcsv', file($path, FILE_IGNORE_NEW_LINES));
            $this->assertSame(['user_id', 'api_token'], $rows[0]);
            $this->assertSame([(string) $user->id, 'legacy-token'], $rows[1]);
            $this->assertSame(0600, fileperms($path) & 0777);
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    #[Test]
    public function import_command_updates_or_creates_default_tokens_for_existing_users(): void
    {
        $user = User::factory()->create();
        $userWithoutDefaultToken = User::factory()->create();
        $blankTokenUser = User::factory()->create();
        $defaultToken = $user->apiTokens()->create(['name' => 'default', 'token' => 'old-token']);
        $personalToken = $user->apiTokens()->create(['name' => 'personal', 'token' => 'personal-token']);
        $blankDefaultToken = $blankTokenUser->apiTokens()->create(['name' => 'default', 'token' => 'unchanged-token']);
        $path = $this->temporaryPath();

        $file = fopen($path, 'w');
        fputcsv($file, ['user_id', 'api_token']);
        fputcsv($file, [$user->id, 'restored-token']);
        fputcsv($file, [$userWithoutDefaultToken->id, 'new-default-token']);
        fputcsv($file, [99999999, 'unknown-user-token']);
        fputcsv($file, [$blankTokenUser->id, '']);
        fclose($file);

        try {
            $this->assertSame(0, Artisan::call('mc-fix:import-default-user-api-tokens', ['path' => $path]));

            $this->assertSame(UserApiToken::hashToken('restored-token'), $defaultToken->fresh()->token);
            $this->assertSame(UserApiToken::hashToken('personal-token'), $personalToken->fresh()->token);
            $this->assertSame(UserApiToken::hashToken('unchanged-token'), $blankDefaultToken->fresh()->token);
            $this->assertSame(
                UserApiToken::hashToken('new-default-token'),
                UserApiToken::query()
                    ->where('owner_id', $userWithoutDefaultToken->id)
                    ->where('name', 'default')
                    ->firstOrFail()
                    ->token
            );
            $this->assertSame(0, UserApiToken::query()->where('owner_id', 99999999)->count());
        } finally {
            unlink($path);
        }
    }

    private function temporaryPath(): string
    {
        return sys_get_temp_dir().'/user-api-tokens-'.bin2hex(random_bytes(8)).'.csv';
    }
}