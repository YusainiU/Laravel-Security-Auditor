<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationPreflight;

final class RemediateCommand extends Command
{
    protected $signature = 'security:remediate {--check : Inspect coordinator prerequisites without executing remediation}';
    protected $description = 'Inspect experimental remediation orchestration prerequisites';

    public function handle(OrchestrationPreflight $preflight): int
    {
        if (!$this->option('check')) {
            $this->error('Automatic execution is not implemented. Use --check for diagnostics.');
            return 2;
        }
        $result = $preflight->inspect();
        $this->line('Orchestration preflight: '.$result);
        if ($result !== 'preflight_passed') return 2;
        $this->info('Point-in-time prerequisites passed. No operation claimed or executed.');
        return 0;
    }
}
