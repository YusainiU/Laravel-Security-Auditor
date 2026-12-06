<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationRequestInspection;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationPreflight;

final class RemediateCommand extends Command
{
    protected $signature = 'security:remediate {--check : Inspect coordinator prerequisites without executing remediation} {--inspect-request : Inspect the next pending request without claiming it}';
    protected $description = 'Inspect experimental remediation orchestration prerequisites';

    public function handle(OrchestrationPreflight $preflight, OrchestrationRequestInspection $inspection): int
    {
        if ($this->option('inspect-request')) {
            if ($this->option('check')) {
                $this->error('Select only one diagnostic option.');
                return 2;
            }
            $result = $inspection->inspect();
            $this->line('Orchestration request: '.$result);
            return in_array($result, ['no_request', 'request_inspected'], true) ? 0 : 2;
        }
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
