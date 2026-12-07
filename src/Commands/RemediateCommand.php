<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationShutdown;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationCoordinator;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationRequestInspection;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationPreflight;

final class RemediateCommand extends Command
{
    protected $signature = 'security:remediate {--check : Inspect coordinator prerequisites without executing remediation} {--inspect-request : Inspect the next pending request without claiming it} {--run-once : Process at most one approved orchestration request}';
    protected $description = 'Inspect or execute experimental remediation orchestration';

    public function handle(OrchestrationPreflight $preflight, OrchestrationRequestInspection $inspection): int
    {
        if (count(array_filter([$this->option('check'), $this->option('inspect-request'), $this->option('run-once')])) !== 1) {
            $this->error('Select exactly one explicit operation.');
            return 2;
        }
        if ($this->option('run-once')) {
            try {
                $result = (new OrchestrationShutdown())->run(fn ($shutdown) => app(OrchestrationCoordinator::class)->runOne($shutdown));
            } catch (\Throwable) {
                $result = 'review_required';
            }
            $this->line('Orchestration execution: '.$result);
            return in_array($result, ['no_request', 'completed'], true) ? 0 : 2;
        }
        if ($this->option('inspect-request')) {
            if ($this->option('check')) {
                $this->error('Select only one diagnostic option.');
                return 2;
            }
            try { $result = $inspection->inspect(); } catch (\Throwable) { $result = 'request_inspection_unavailable'; }
            $this->line('Orchestration request: '.$result);
            return in_array($result, ['no_request', 'request_inspected'], true) ? 0 : 2;
        }
        if (!$this->option('check')) {
            $this->error('Use --check for diagnostics.');
            return 2;
        }
        try { $result = $preflight->inspect(); } catch (\Throwable) { $result = 'preflight_unavailable'; }
        $this->line('Orchestration preflight: '.$result);
        if ($result !== 'preflight_passed') return 2;
        $this->info('Point-in-time prerequisites passed. No operation claimed or executed.');
        return 0;
    }
}
