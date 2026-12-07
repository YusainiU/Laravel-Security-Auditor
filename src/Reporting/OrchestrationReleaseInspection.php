<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\DB;

final class OrchestrationReleaseInspection
{
    // Internal console inspection only. No ownership takeover or mutation.
    public function inspect(DeploymentLock $lock, ConfirmableHostQuiescence $host, string $id): string
    {
        try {
            if (!app()->runningInConsole() || app()->environment('production')
                || !function_exists('posix_geteuid') || posix_geteuid() <= 0
                || !$lock->held(DeploymentLock::path())) return 'inspection_unavailable';
            $row = DB::table('security_auditor_orchestrations')->useWritePdo()->where('id',$id)->first();
            if (!$row || (int)$row->active_slot !== 1
                || !in_array($row->state,['release_pending','review_required'],true)) return 'inspection_unavailable';
            if (!(bool)$row->host_release_intent) return 'no_release_intent';
            clearstatcache(true);
            $path = storage_path('framework/down');
            if (config('app.maintenance.driver','file') !== 'file' || app()->isDownForMaintenance()
                || file_exists($path) || is_link($path)) return 'release_uncertain';
            $held = $host->held($id);
            $released = $host->released($id);
            if (!$lock->held(DeploymentLock::path())) return 'inspection_unavailable';
            return !$held && $released ? 'release_evidence_present' : 'release_uncertain';
        } catch (\Throwable) {
            return 'inspection_unavailable';
        }
    }
}
