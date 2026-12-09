<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\DB;

final class OrchestrationQueueSettlement
{
    // A read-only observation, not a lock. Caller must hold host-wide
    // quiescence and prevent new submissions throughout release.
    public function settled(string $remediationId, string $userId, string $status = 'completed'): bool
    {
        if (!in_array($status, ['completed', 'stopped'], true)) return false;
        return $this->check($remediationId, $userId, $status);
    }

    public function settledForLifecycle(): bool
    {
        return $this->check(null, null, null);
    }

    private function check(?string $remediationId, ?string $userId, ?string $status): bool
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
            if ($remediationId !== null) {
                if (!(clone $history)->where('id',$remediationId)->where('user_id',$userId)
                    ->where('scanner','composer-orchestrated')->whereNull('source_backup_id')->where('status',$status)->exists()) return false;
                $history->where('id','<>',$remediationId);
            }
            return !$history->whereNotIn('status',['completed','refused','failed','rolled_back'])
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')->from('security_auditor_history_acknowledgements as a')
                        ->whereColumn('a.remediation_id','security_auditor_remediations.id')
                        ->whereColumn('a.original_message','security_auditor_remediations.message')
                        ->where('security_auditor_remediations.status','stopped')
                        ->where('security_auditor_remediations.scanner','composer-rollback');
                })
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')->from('security_auditor_orchestrations as o')
                        ->whereColumn('o.remediation_id','security_auditor_remediations.id')
                        ->where('o.state','refused')->whereNull('o.active_slot')
                        ->where('o.host_release_intent',true)->where('o.owns_maintenance',false)
                        ->where('security_auditor_remediations.status','stopped')
                        ->where('security_auditor_remediations.message','Baseline application verification failed; no dependency changes applied.');
                })->exists();
        } catch (\Throwable) {
            return false;
        }
    }
}
