<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Reporting\{DeploymentLock, FinalizedRecoveryEvidence};

final class RecoveryReconcileCommand extends Command
{
    protected $signature = 'security:recovery-reconcile {id} {--confirm-quiesced : Confirm all competing application processes are stopped}';
    protected $description = 'Inspect finalized recovery evidence and interrupted operation history without changing state';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        try {
            if (!$this->option('confirm-quiesced') || !app()->isDownForMaintenance()) {
                throw new \RuntimeException('Maintenance mode and explicit process quiescence confirmation required');
            }
            if (!$lock->acquire(DeploymentLock::path())) {
                throw new \RuntimeException('Deployment lock occupied');
            }
            $id = (string)$this->argument('id');
            $evidence = (new FinalizedRecoveryEvidence())->verify(base_path(), storage_path('app/security-auditor'), $id);
            $record = Remediation::query()->whereKey($id)->firstOrFail();
            if ($record->backup_id !== $id || !in_array($record->scanner, ['composer','composer-rollback'], true)
                || !in_array($record->status, ['running','interrupted','rolled_back','recovery_failed','completed'], true)) {
                throw new \RuntimeException('Operation history does not match recoverable evidence');
            }
            $this->line(json_encode([
                'evidence'=>$evidence,
                'history'=>['id'=>$id,'status'=>$record->status,'scanner'=>$record->scanner,
                    'backup_id'=>$record->backup_id,'finished_at'=>$record->finished_at],
                'mode'=>'inspection_only',
                'queue_changed'=>false,
                'history_changed'=>false,
                'cache_changed'=>false,
            ], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
            $this->warn('Inspection only. Keep workers stopped; queue and history reconciliation are not yet enabled.');
            return 0;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Recovery reconciliation inspection refused. Review application logs and retained evidence.');
            return 1;
        } finally {
            $lock->release();
        }
    }
}
