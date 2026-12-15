<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ProvisionHostedDemoAdminCommand extends Command
{
    protected $signature = 'hosted-demo:provision-admin';

    protected $description = 'Disabled; use the protected manual first-admin workflow';

    public function handle(): int
    {
        $this->error('Direct interactive provisioning is disabled. Use the protected manual first-admin GitHub workflow.');

        return self::FAILURE;
    }
}
