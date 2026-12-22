<?php

namespace App\Console\Commands;

use App\Services\Security\SecretStore;
use Illuminate\Console\Command;

class ArkasPasswordStatusCommand extends Command
{
    protected $signature = 'arkas:password:status';

    protected $description = 'Check whether the encrypted ARKAS database password is configured (no secret is printed)';

    public function handle(SecretStore $secrets): int
    {
        return $secrets->hasArkasPassword() ? self::SUCCESS : self::FAILURE;
    }
}
