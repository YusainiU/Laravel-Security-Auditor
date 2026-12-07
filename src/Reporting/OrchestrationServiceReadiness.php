<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\DB;

final class OrchestrationServiceReadiness
{
    public const TTL = 90;

    // A completed invocation is an observation, not a lease or authorization.
    public static function classify(bool $enabled, bool $unresolved, mixed $record, int $now): string
    {
        if ($unresolved) return 'review_required';
        if (!$enabled) return 'disabled';
        if (!is_array($record) || !is_int($record['at'] ?? null)
            || $record['at'] <= 0 || $record['at'] > $now
            || !is_string($record['result'] ?? null)) return 'unavailable';
        if ($record['at'] <= $now - self::TTL) return 'stale';
        return match ($record['result']) {
            'no_request', 'completed' => 'recently_verified',
            'review_required' => 'review_required',
            default => 'unavailable',
        };
    }

    // Read from the primary database. Active operations are conservatively
    // classified as requiring review; this cannot establish process liveness.
    public function inspect(): string
    {
        try {
            $unresolved = DB::table('security_auditor_orchestrations')->useWritePdo()
                ->where(function ($query) {
                    $query->whereNotIn('state',['requested','completed','refused'])
                        ->orWhereNotNull('active_slot');
                })->exists();
            if ($unresolved) return 'review_required';
            $row = DB::table('security_auditor_service_observations')->useWritePdo()->where('id',1)->first();
            return self::classify(config('security-auditor.orchestration.enabled') === true
                && config('security-auditor.remediation.enabled') === true,
                $unresolved, $row ? ['at'=>(int)$row->observed_at,'result'=>$row->result] : null,time());
        } catch (\Throwable) {
            return 'unavailable';
        }
    }
}
