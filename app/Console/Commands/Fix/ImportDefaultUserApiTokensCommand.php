<?php

namespace App\Console\Commands\Fix;

use App\Models\User;
use App\Models\UserApiToken;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('mc-fix:import-default-user-api-tokens {path : Path to the exported CSV file}')]
#[Description('Import default user API tokens from a CSV export.')]
class ImportDefaultUserApiTokensCommand extends Command
{
    public function handle(): int
    {
        $path = $this->argument('path');
        $file = @fopen($path, 'r');
        if ($file === false) {
            $this->error("Unable to open {$path}.");
            return self::FAILURE;
        }

        $header = fgetcsv($file, null, ',', '"', '\\');
        if ($header !== ['user_id', 'api_token']) {
            fclose($file);
            $this->error('The input file must be a CSV with user_id and api_token columns.');
            return self::FAILURE;
        }

        $imported = 0;
        while (($row = fgetcsv($file, null, ',', '"', '\\')) !== false) {
            if (count($row) !== 2 || ! ctype_digit((string) $row[0])) {
                fclose($file);
                $this->error('The input file contains a row with an invalid user ID or column count.');
                return self::FAILURE;
            }

            $token = $row[1];
            if (blank($token)) {
                continue;
            }

            $apiToken = UserApiToken::query()
                ->where('owner_id', (int) $row[0])
                ->where('name', 'default')
                ->first();

            if ($apiToken === null) {
                if (! User::query()->whereKey((int) $row[0])->exists()) {
                    continue;
                }

                UserApiToken::create([
                    'owner_id' => (int) $row[0],
                    'name' => 'default',
                    'token' => $token,
                ]);
                $imported++;
                continue;
            }

            $apiToken->token = $token;
            $apiToken->save();
            $imported++;
        }

        fclose($file);
        $this->info("Imported {$imported} default API tokens.");
        return self::SUCCESS;
    }
}
