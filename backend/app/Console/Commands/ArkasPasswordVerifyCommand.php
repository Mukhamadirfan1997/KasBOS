<?php

namespace App\Console\Commands;

use App\Services\Arkas\ArkasClient;
use App\Services\Arkas\ArkasDbIdentity;
use Illuminate\Console\Command;
use Throwable;

class ArkasPasswordVerifyCommand extends Command
{
    protected $signature = 'arkas:password:verify';

    protected $description = 'Verify that the stored ARKAS password can read the current database (no secret is printed)';

    public function handle(ArkasClient $client, ArkasDbIdentity $identity): int
    {
        try {
            $client->connect();
            $school = $identity->current();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Passphrase ARKAS valid dan database dapat dibaca. NPSN: ' . $school['npsn']);

        return self::SUCCESS;
    }
}
