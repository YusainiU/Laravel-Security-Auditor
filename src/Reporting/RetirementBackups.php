<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\DB;

final class RetirementBackups
{
    // Called under the deployment lock. Missing evidence for a retired row blocks deletion.
    public static function protectedIds(): array
    {
        $retired = DB::table('security_auditor_orchestrations')->useWritePdo()
            ->where('state', 'retired')->pluck('remediation_id', 'id');
        // Preserve the original recovery point throughout review, including before
        // the optional ledger is installed. Consult primary metadata even if the
        // orchestration record has disappeared or changed state.
        $ids = DB::table('security_auditor_orchestrations')->useWritePdo()
            ->whereNotNull('active_slot')->where('state', '<>', 'retired')->pluck('remediation_id')->all();
        $db = DB::connection();
        if ($retired->isEmpty()) {
            $sql = match ($db->getDriverName()) {
                'sqlite' => "SELECT 1 FROM main.sqlite_master WHERE type = 'table' AND name = ?",
                'mysql', 'mariadb' => 'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                default => null, // Optional ledger unsupported on this driver.
            };
            if (!$sql || !$db->selectFromWriteConnection($sql, [$db->getTablePrefix().'security_auditor_retirements'])) {
                return $ids;
            }
        }
        foreach (DB::table('security_auditor_retirements')->useWritePdo()
            ->get(['operation_id','remediation_id','baseline_id']) as $row) {
            if ($retired->pull($row->operation_id) !== $row->remediation_id) {
                throw new \RuntimeException('Retirement history mismatch.');
            }
            $ids[] = $row->remediation_id;
            $ids[] = $row->baseline_id;
        }
        if ($retired->isNotEmpty()) throw new \RuntimeException('Missing retirement history.');
        return $ids;
    }
}
