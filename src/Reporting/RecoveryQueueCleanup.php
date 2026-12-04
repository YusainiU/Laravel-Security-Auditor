<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Models\Remediation;

final class RecoveryQueueCleanup
{
    public static function run($db, string $table, array $matches, string $id): void
    {
        if (count($matches) !== 1 || $db !== (new Remediation())->getConnection()) {
            throw new \RuntimeException('Exact match and shared database connection required');
        }
        $db->transaction(function () use ($db,$table,$matches,$id): void {
                    $expected = $matches[0];
                    $current = Remediation::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                    if ($current->status !== 'recovered' || $current->backup_id !== $id) {
                        throw new \RuntimeException('Recovery history changed');
                    }
                    $rows = $db->table($table)->where('queue','security-remediation')->lockForUpdate()->get();
                    // Dedicated queue must contain only the abandoned job. Refuse ambiguous or competing work.
                    if ($rows->count() !== 1) throw new \RuntimeException('Dedicated queue is not isolated');
                    $row = $rows->first();
                    if ((string)$row->id !== (string)$expected['id']
                        || !\Simplydigital\SecurityAuditor\Reporting\AbandonedDatabaseJob::matches($row,$id,$current->scanner)
                        || (string)$row->reserved_at !== (string)$expected['reserved_at']
                        || hash('sha256',$row->payload) !== $expected['payload_sha256']) {
                        throw new \RuntimeException('Abandoned job identity changed');
                    }
                    $history = $current->verification ?? [];
                    if (($history['reconciliation']['queue_cleanup_pending'] ?? null) !== true) {
                        throw new \RuntimeException('Missing recorded recovery evidence');
                    }
                    if ($db->table($table)->where('id',$row->id)->where('queue',$row->queue)
                        ->where('attempts',$row->attempts)->where('reserved_at',$row->reserved_at)
                        ->where('payload',$row->payload)->delete() !== 1) {
                        throw new \RuntimeException('Queue deletion failed');
                    }
                    $history['reconciliation']['queue_cleanup_pending'] = false;
                    $history['reconciliation']['removed_job'] = $expected;
                    $history['reconciliation']['queue_cleaned_at'] = gmdate('c');
                    if (!$current->forceFill(['verification'=>$history,
                        'message'=>'Restored snapshot verified and abandoned job removed. Cache review pending; keep offline.'])->saveOrFail()) {
                        throw new \RuntimeException('Recovery history persistence refused');
                    }
                });
    }
}
