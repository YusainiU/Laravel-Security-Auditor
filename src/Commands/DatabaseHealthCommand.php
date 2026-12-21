<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DatabaseHealthCommand extends Command
{
    protected $signature = 'security-health:database';
    protected $description = 'Verify Laravel can query its configured database using the write connection';

    public function handle(): int
    {
        try {
            if (DB::connection()->selectOne('select 1', [], false) !== null) {
                $this->info('Application database health check passed.');

                return self::SUCCESS;
            }
        } catch (\Throwable) {
            // Keep database connection details out of command output.
        }

        $this->error('Application database health check failed.');

        return self::FAILURE;
    }
}
