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
        if ($retired->isEmpty()) return [];
        $ids = [];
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
