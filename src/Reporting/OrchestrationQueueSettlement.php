<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\DB;

final class OrchestrationQueueSettlement
{
    // A read-only observation, not a lock. Caller must hold host-wide
    // quiescence and prevent new submissions throughout release.
    public function settled(string $remediationId, string $userId): bool
    {
        try {
            $name = config('security-auditor.remediation.connection');
            if (!is_string($name) || $name === '') return false;
            $connections = config('queue.connections');
            $queue = is_array($connections) ? ($connections[$name] ?? null) : null;
            $failed = config('queue.failed');
            if (!is_array($queue) || ($queue['driver'] ?? null) !== 'database'
                || !is_array($failed) || !in_array($failed['driver'] ?? null, ['database','database-uuids'],true)) return false;
            $jobs = $queue['table'] ?? null;
            $failures = $failed['table'] ?? null;
            $queueDb = $queue['connection'] ?? null;
            $failedDb = $failed['database'] ?? null;
            foreach ([$jobs,$failures] as $table) {
                if (!is_string($table) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$table)) return false;
            }
            foreach ([$queueDb,$failedDb] as $database) {
                if ($database !== null && (!is_string($database) || $database === '')) return false;
            }
            // Include delayed and reserved rows, irrespective of availability.
            if (DB::connection($queueDb)->table($jobs)->useWritePdo()->where('queue',WorkerReadiness::QUEUE)->exists()) return false;
            // Conservatively block failures on the dedicated queue across aliases.
            if (DB::connection($failedDb)->table($failures)->useWritePdo()->where('queue',WorkerReadiness::QUEUE)->exists()) return false;
            $history = DB::table('security_auditor_remediations')->useWritePdo();
            if (!(clone $history)->where('id',$remediationId)->where('user_id',$userId)
                ->where('scanner','composer-orchestrated')->whereNull('source_backup_id')->where('status','completed')->exists()) return false;
            return !$history->where('id','<>',$remediationId)
                ->whereNotIn('status',['completed','refused','failed','rolled_back'])->exists();
        } catch (\Throwable) {
            return false;
        }
    }
}
