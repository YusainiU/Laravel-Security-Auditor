<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\{ConfirmableHostQuiescence, DeploymentLock, HostQuiescence, HostQuiescenceProtocol, OrchestrationRepository, OrchestrationServiceIdentity};

final class OrchestrationReconcileCommand extends Command
{
    protected $signature = 'security:orchestration-reconcile {operation} {revision} {--confirm-reviewed}';
    protected $description = 'Settle the history of an operation whose host release was independently confirmed';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        try {
            $id = (string) $this->argument('operation');
            $revision = filter_var($this->argument('revision'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if (!app()->runningInConsole() || app()->environment('production')
                || !OrchestrationServiceIdentity::allowed() || !$this->option('confirm-reviewed')
                || !HostQuiescenceProtocol::validOperationId($id) || $revision === false
                || !$lock->acquire(DeploymentLock::path())) {
                throw new \RuntimeException('Review prerequisites unavailable.');
            }

            $host = app(HostQuiescence::class);
            $repository = app(OrchestrationRepository::class);
            if (!$host instanceof ConfirmableHostQuiescence
                || (!$repository->reconcileStoppedRelease($lock, $host, $id, $revision)
                    && !$repository->reconcileCompletedRelease($lock, $host, $id, $revision))) {
                throw new \RuntimeException('Release evidence is unavailable or stale.');
            }

            $this->info('Previously confirmed host release reconciled.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Orchestration reconciliation refused. Review retained evidence.');
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
