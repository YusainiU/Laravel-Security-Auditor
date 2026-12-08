<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class OrchestrationRepository
{
    private const TABLE = 'security_auditor_orchestrations';

    public function create(string $id, string $remediationId, string $userId, ?ApprovedOrchestrationPayload $approval = null): void
    {
        if (!Str::isUuid($id) || !Str::isUuid($remediationId) || $userId === '' || strlen($userId) > 191) {
            throw new \InvalidArgumentException('Invalid orchestration identity.');
        }
        $approval?->assertFresh(time());
        DB::table(self::TABLE)->insert([
            'id' => $id, 'remediation_id' => $remediationId, 'user_id' => $userId,
            'state' => 'requested', 'revision' => 0,
            'approved_payload' => $approval?->encode(),
            'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);
    }

    public function hasUnresolvedOperation(): bool
    {
        return DB::table(self::TABLE)->useWritePdo()->where(function ($query) {
            $query->whereNotIn('state', ['requested', 'completed', 'refused'])->orWhereNotNull('active_slot');
        })->exists();
    }

    // Call only under host-wide exclusive coordination. This is not a lock.
    public function nextRequest(): ?object
    {
        if ($this->hasUnresolvedOperation()) {
            throw new \RuntimeException('Unresolved orchestration requires independent review.');
        }
        return DB::table(self::TABLE)->useWritePdo()->where('state', 'requested')
            ->orderBy('created_at')->orderBy('id')
            ->first(['id', 'remediation_id', 'user_id', 'revision', 'approved_payload']);
    }

    // Only before claiming or touching host state; both records change atomically.
    public function refuseRequested(object $request): bool
    {
        return DB::transaction(function () use ($request): bool {
            $changed = DB::table(self::TABLE)->where('id', $request->id)
                ->where('remediation_id', $request->remediation_id)->where('user_id', $request->user_id)
                ->where('state', 'requested')->where('revision', 0)
                ->whereNull('owner_digest')->whereNull('active_slot')
                ->where('owns_maintenance', false)->whereNull('maintenance_digest')
                ->update(['state' => 'refused', 'revision' => 1, 'updated_at' => Carbon::now()]);
            if ($changed !== 1) return false;
            $history = DB::table('security_auditor_remediations')->where('id', $request->remediation_id)
                ->where('user_id', $request->user_id)->where('scanner', 'composer-orchestrated')
                ->whereNull('source_backup_id')->where('status', 'queued')
                ->update(['status' => 'refused', 'message' => 'Approval invalid or no longer authorized. Run a fresh preview.',
                    'finished_at' => Carbon::now(), 'updated_at' => Carbon::now()]);
            if ($history !== 1) throw new \RuntimeException('Request history mismatch; independent review required.');
            return true;
        });
    }

    public function claim(string $id): ?string
    {
        $token = bin2hex(random_bytes(32));
        try {
        $changed = DB::table(self::TABLE)->where('id', $id)
            ->where('state', 'requested')->where('revision', 0)->whereNull('owner_digest')->whereNull('active_slot')
            ->update(['state' => 'preparing', 'revision' => 1, 'active_slot' => 1,
                'owner_digest' => hash('sha256', $token), 'updated_at' => Carbon::now()]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return null;
        }
        return $changed === 1 ? $token : null;
    }

    private function owned(string $id, string $token, int $revision)
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token) || $revision < 1) {
            throw new \InvalidArgumentException('Invalid orchestration ownership.');
        }
        return DB::table(self::TABLE)->useWritePdo()->where('id', $id)
            ->where('owner_digest', hash('sha256', $token))->where('revision', $revision)->where('active_slot', 1);
    }

    public function ownsExecution(string $id, string $token, int $revision, string $remediationId, string $userId, string $digest): bool
    {
        return $this->owned($id, $token, $revision)
            ->where('state', 'executing')->where('remediation_id', $remediationId)
            ->where('user_id', $userId)->where('owns_maintenance', true)
            ->where('maintenance_digest', $digest)->exists();
    }

    // Evidence only: caller must still establish live host and lock ownership.
    public function ownsRelease(string $id, string $token, int $revision, string $remediationId, string $userId, string $digest): bool
    {
        return $this->owned($id, $token, $revision)
            ->where('state', 'release_pending')->where('remediation_id', $remediationId)
            ->where('user_id', $userId)->where('owns_maintenance', true)
            ->where('maintenance_digest', $digest)->exists();
    }

    // Caller independently verifies maintenance is absent and host exclusion held.
    public function recordHostReleaseIntent(string $id, string $token, int $revision): bool
    {
        return $this->owned($id,$token,$revision)->where('state','release_pending')
            ->where('owns_maintenance',true)->whereNotNull('maintenance_digest')
            ->where('host_release_intent',false)
            ->update(['host_release_intent'=>true,'revision'=>$revision+1,'updated_at'=>Carbon::now()]) === 1;
    }

    // Only after positive adapter-specific confirmation, never merely !held().
    public function confirmHostRelease(string $id, string $token, int $revision): bool
    {
        return $this->owned($id,$token,$revision)->where('state','release_pending')
            ->where('host_release_intent',true)
            ->update(['state'=>'completed','active_slot'=>null,'revision'=>$revision+1,'updated_at'=>Carbon::now()]) === 1;
    }

    // Administrative reconciliation: no dependency execution or host mutation.
    public function reconcileStoppedRelease(DeploymentLock $lock, ConfirmableHostQuiescence $host, string $id, int $revision): bool
    {
        if (!OrchestrationServiceIdentity::allowed()
            || !$lock->held(DeploymentLock::path())
            || (new OrchestrationReleaseInspection())->inspect($lock, $host, $id) !== 'release_evidence_present') return false;
        return DB::transaction(function () use ($lock, $host, $id, $revision): bool {
            $query = DB::table(self::TABLE)->where('id', $id)->where('revision', $revision)
                ->whereIn('state', ['release_pending', 'review_required'])->where('active_slot', 1)
                ->where('owns_maintenance', true)->where('host_release_intent', true);
            $row = (clone $query)->lockForUpdate()->first();
            if (!$row) return false;
            $history = DB::table('security_auditor_remediations')->where('id', $row->remediation_id)
                ->where('user_id', $row->user_id)->where('scanner', 'composer-orchestrated')
                ->where('status', 'stopped')->whereNull('source_backup_id')->whereNull('backup_id')
                ->whereNull('package_changes')->whereNull('after_count')
                ->where('message', 'Baseline application verification failed; no dependency changes applied.')
                ->lockForUpdate()->first();
            if (!$history) return false;
            $approval = ApprovedOrchestrationPayload::decode($row->approved_payload);
            if (!hash_equals($approval->fingerprint, \Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint())) return false;
            (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path()))->assertClear();
            $backup = storage_path('app/security-auditor/backups/'.$row->remediation_id);
            if (file_exists($backup) || is_link($backup)) return false;
            if (!(new OrchestrationQueueSettlement())->settled($row->remediation_id, $row->user_id, 'stopped')) return false;
            if ((new OrchestrationReleaseInspection())->inspect($lock, $host, $id) !== 'release_evidence_present') return false;
            return $query->update(['state'=>'refused','active_slot'=>null,'owns_maintenance'=>false,
                'revision'=>$revision+1,'updated_at'=>Carbon::now()]) === 1;
        });
    }

    public function reconcileCompletedRelease(DeploymentLock $lock, ConfirmableHostQuiescence $host, string $id, int $revision): bool
    {
        $inspection = new OrchestrationReleaseInspection();
        if (!OrchestrationServiceIdentity::allowed()
            || $inspection->inspect($lock, $host, $id) !== 'release_evidence_present') return false;

        return DB::transaction(function () use ($lock, $host, $id, $revision, $inspection): bool {
            $query = DB::table(self::TABLE)->where('id', $id)->where('revision', $revision)
                ->whereIn('state', ['release_pending', 'review_required'])->where('active_slot', 1)
                ->where('owns_maintenance', true)->whereNotNull('maintenance_digest')->where('host_release_intent', true);
            $row = (clone $query)->lockForUpdate()->first();
            if (!$row) return false;

            $history = DB::table('security_auditor_remediations')->where('id', $row->remediation_id)
                ->where('user_id', $row->user_id)->where('scanner', 'composer-orchestrated')
                ->where('status', 'completed')->whereNull('source_backup_id')
                ->whereColumn('backup_id', 'id')->lockForUpdate()->first();
            if (!$history || !is_string($history->verification)) return false;
            $evidence = json_decode($history->verification, true, 512, JSON_THROW_ON_ERROR);
            $fingerprint = $evidence['release_fingerprint'] ?? null;
            $vendorDigest = $evidence['release_vendor_digest'] ?? null;
            if (($evidence['baseline']['status'] ?? null) !== 'passed' || ($evidence['after']['status'] ?? null) !== 'passed'
                || !is_string($fingerprint) || !is_string($vendorDigest)) return false;

            (new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path()))->assertClear();
            if (!hash_equals($vendorDigest, (new DependencySnapshot())->liveDigest(base_path('vendor')))
                || !hash_equals($fingerprint, \Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint())
                || !(new OrchestrationQueueSettlement())->settled($row->remediation_id, $row->user_id)
                || $inspection->inspect($lock, $host, $id) !== 'release_evidence_present') return false;

            return $query->update(['state'=>'completed', 'active_slot'=>null, 'owns_maintenance'=>false,
                'revision'=>$revision+1, 'updated_at'=>Carbon::now()]) === 1;
        });
    }

    public function transition(string $id, string $token, int $revision, string $from, string $to): bool
    {
        OrchestrationState::assertTransition($from, $to);
        if ($to === 'completed') throw new \LogicException('Host release confirmation required.');
        // Refusal is only safe before maintenance ownership has been recorded.
        $query = $this->owned($id, $token, $revision)->where('state', $from);
        if ($to === 'refused') {
            $query->where('owns_maintenance', false);
        }
        return $query->update(['state' => $to, 'revision' => $revision + 1,
            'active_slot' => in_array($to, ['completed', 'refused'], true) ? null : 1,
            'updated_at' => Carbon::now()]) === 1;
    }

    // Records evidence only; caller must independently establish ownership of
    // the actual maintenance transition under the deployment coordination lock.
    public function recordMaintenance(string $id, string $token, int $revision, string $digest): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $digest)) {
            throw new \InvalidArgumentException('Invalid maintenance evidence.');
        }
        return $this->owned($id, $token, $revision)->where('state', 'preparing')
            ->where('owns_maintenance', false)->whereNull('maintenance_digest')
            ->update(['owns_maintenance' => true, 'maintenance_digest' => $digest,
                'revision' => $revision + 1, 'updated_at' => Carbon::now()]) === 1;
    }
}
