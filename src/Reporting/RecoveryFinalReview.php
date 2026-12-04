<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Models\Remediation;
use Illuminate\Contracts\Cache\Lock;

final class RecoveryFinalReview
{
    public static function assertSingleMutation(bool $record, bool $remove, bool $finish): void
    {
        if ((int)$record + (int)$remove + (int)$finish > 1) {
            throw new \RuntimeException('Choose only one reconciliation mutation per invocation');
        }
    }

    public static function run($db, string $table, string $id, Lock $lock, callable $verify): void
    {
        if ($db !== (new Remediation())->getConnection()) {
            throw new \RuntimeException('Shared database connection required');
        }
        if (!$lock->get()) {
            throw new \RuntimeException('Audit lock remains occupied');
        }
        try {
            $verify();
            $db->transaction(function () use ($db,$table,$id,$lock): void {
                $record = Remediation::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                if ($record->status !== 'recovered' || $record->backup_id !== $id
                    || ($record->verification['reconciliation']['queue_cleanup_pending'] ?? null) !== false
                    || $db->table($table)->where('queue','security-remediation')->exists()
                    || !$lock->isOwnedByCurrentProcess()) {
                    throw new \RuntimeException('Final review prerequisites not satisfied');
                }
                $history = $record->verification;
                $history['reconciliation']['review_finished_at'] = gmdate('c');
                if (Remediation::query()->whereKey($id)->where('status','recovered')
                    ->where('backup_id',$id)->update([
                        'status'=>'reconciled',
                        'verification'=>json_encode($history, JSON_THROW_ON_ERROR),
                        'message'=>'Recovery history and queue reconciled. Operator must review application before returning to service.',
                    ]) !== 1) {
                    throw new \RuntimeException('Recovery history changed');
                }
            });
        } finally {
            $lock->release();
        }
    }
}
