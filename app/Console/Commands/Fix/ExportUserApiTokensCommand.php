<?php

namespace App\Console\Commands\Fix;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('mc-fix:export-user-api-tokens {path : Path to the new CSV file}')]
#[Description('Export user IDs and legacy API tokens to a private CSV file.')]
class ExportUserApiTokensCommand extends Command
{
    public function handle(): int
    {
        $path = $this->argument('path');
        $oldUmask = umask(0077);
        try {
            $file = @fopen($path, 'x');
        } finally {
            umask($oldUmask);
        }

        if ($file === false) {
            $this->error("Unable to create {$path}; make sure the path does not already exist and its directory is writable.");
            return self::FAILURE;
        }

        $writeFailed = fputcsv($file, ['user_id', 'api_token'], ',', '"', '\\', "\n") === false;
        if (! $writeFailed) {
            foreach (User::query()->select(['id', 'api_token'])->orderBy('id')->cursor() as $user) {
                if (fputcsv($file, [$user->id, $user->api_token], ',', '"', '\\', "\n") === false) {
                    $writeFailed = true;
                    break;
                }
            }
        }

        if (! fclose($file)) {
            $writeFailed = true;
        }

        if ($writeFailed) {
            @unlink($path);
            $this->error("Unable to write the API token export to {$path}.");
            return self::FAILURE;
        }

        $this->info("Exported user API tokens to {$path}.");
        return self::SUCCESS;
    }
}