<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\{Cache, DB};
use Simplydigital\SecurityAuditor\Models\Remediation;

final class PreMutationReconciliation
{
    public function run(string $id, ?string $reference): void
    {
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $id)) {
            throw new \DomainException('Provide the exact remediation UUID.');
        }
        if ($reference !== null && !preg_match('/^[A-Z][A-Z0-9]{1,11}-[0-9]{1,16}$/D', $reference)) {
            throw new \DomainException('Provide an incident reference in the form INC-123.');
        }

        $production = app(ProductionRemediation::class);
        $production->run(false, function (string $connection) use ($production, $id, $reference): int {
            if (config('queue.connections.'.$connection.'.driver') !== 'database') {
                throw new \DomainException('Pre-mutation review requires the dedicated database queue.');
            }
            return $production->work($id, function () use ($production, $connection, $id, $reference): int {
                $worker = Cache::lock('security-auditor:production-worker', 1900);
                if (!$worker->get()) {
                    throw new \DomainException('A production remediation consumer is active.');
                }
                $deployment = new DeploymentLock();
                $audit = null;
                try {
                    $audit = Cache::lock('security-auditor:web-audit', 1900);
                    if (!$deployment->acquire(DeploymentLock::path()) || !$audit->get()) {
                        throw new \DomainException('Deployment or audit work is active.');
                    }

                    if (!RemediationHistorySchema::compatible()) {
                        throw new \DomainException(RemediationHistorySchema::HINT);
                    }

                    $this->assertIdle($connection, $id);
                    $record = $this->history($id)->first();
                    if ($record === null || ($record->verification['baseline']['status'] ?? null) !== 'passed'
                        || count($record->verification) !== 1) {
                        throw new \DomainException('History does not identify an unresolved Composer operation with baseline-only verification.');
                    }

                    $digest = $this->verifyEvidence($id);
                    $verification = app(ApplicationVerification::class);
                    $verification->preflight();
                    $health = $verification->run();
                    if (($health['status'] ?? null) !== 'passed') {
                        throw new \DomainException('Fresh maintenance application health verification failed.');
                    }
                    if ($this->verifyEvidence($id) !== $digest) {
                        throw new \DomainException('Backup evidence changed during review.');
                    }

                    $production->assertActive($id, $deployment);
                    if (!$worker->isOwnedByCurrentProcess() || !$audit->isOwnedByCurrentProcess()) {
                        throw new \DomainException('Worker or audit lock ownership changed.');
                    }
                    $this->assertIdle($connection, $id);
                    if ($reference === null) {
                        return 0;
                    }

                    $history = $record->verification;
                    $history['pre_mutation_review'] = [
                        'incident_reference' => $reference,
                        'operator_uid' => posix_geteuid(),
                        'verified_at' => gmdate('c'),
                        'previous_status' => 'running',
                        'reason' => 'unsafe_runtime_mode',
                        'backup_digest' => $digest,
                        'health' => $health,
                    ];
                    $db = $record->getConnection();
                    $db->transaction(function () use ($id, $record, $history): void {
                        $message = 'Verified pre-mutation permission stop reviewed. Keep traffic held until permission and served application checks pass.';
                        $current = $this->history($id)->lockForUpdate()->first();
                        if ($current === null || $current->getRawOriginal() !== $record->getRawOriginal()) {
                            throw new \DomainException('Operation history changed during review.');
                        }
                        $updated = $this->history($id)->update([
                                'status' => 'stopped',
                                'message' => $message,
                                'finished_at' => now(),
                                'verification' => json_encode($history, JSON_THROW_ON_ERROR),
                            ]);
                        $saved = Remediation::query()->useWritePdo()->find($id);
                        if ($updated !== 1 || $saved?->status !== 'stopped' || $saved->finished_at === null
                            || $saved->message !== $message || ($saved->verification['pre_mutation_review'] ?? null) != $history['pre_mutation_review']) {
                            throw new HistoryPersistenceFailure();
                        }
                    });
                    return 0;
                } finally {
                    try {
                        $audit?->release();
                    } finally {
                        try {
                            $deployment->release();
                        } finally {
                            $worker->release();
                        }
                    }
                }
            });
        });
    }

    private function history(string $id): \Illuminate\Database\Eloquent\Builder
    {
        return Remediation::query()->useWritePdo()->whereKey($id)
            ->where('status', 'running')->where('scanner', 'composer')->where('backup_id', $id)
            ->whereNotNull('started_at')->whereNotNull('before_count')
            ->whereNull(['source_backup_id', 'message', 'after_count', 'recovery_count', 'package_changes', 'finished_at']);
    }

    private function assertIdle(string $connection, string $id): void
    {
        $config = config('queue.connections.'.$connection);
        $busy = DB::connection($config['connection'] ?? null)->table($config['table'])->useWritePdo()
            ->where('queue', WorkerReadiness::QUEUE)->exists();
        $orchestrated = DB::table('security_auditor_orchestrations')->useWritePdo()
            ->where(fn ($query) => $query->where('remediation_id', $id)->orWhere('state', 'requested'))->exists();
        if ($busy || $orchestrated || Remediation::hasBlockingHistory($id)
            || (new OrchestrationRepository())->hasUnresolvedOperation()) {
            throw new \DomainException('Queued or reserved remediation work or conflicting operation history exists.');
        }
    }

    private function verifyEvidence(string $id): string
    {
        $root = storage_path('app/security-auditor');
        $workspace = $root.'/live-recovery';
        $backup = $root.'/backups/'.$id;
        try {
            (new LiveRecoveryState($workspace, base_path()))->assertClear();
        } catch (\Throwable) {
            throw new \DomainException('The recovery workspace is unsafe or a pending marker exists. Preserve the evidence.');
        }
        $transaction = $workspace.'/transaction-'.$id;
        if (file_exists($transaction) || is_link($transaction)) {
            throw new \DomainException('Recovery transaction evidence exists. Use the interrupted recovery procedure.');
        }
        if (!WorkerPermissions::privateDirectory($backup, posix_geteuid())) {
            throw new \DomainException('The operation backup is missing or is not private to the maintenance account.');
        }
        $inventory = (new BackupInventory())->inspect($root.'/backups', $id);
        if (($inventory['status'] ?? null) !== 'verified') {
            throw new \DomainException('Backup manifest or lockfile evidence is missing or invalid.');
        }
        foreach ($inventory['files'] as $file => $evidence) {
            $path = base_path($file);
            if (!WorkerPermissions::safePath($path) || @hash_file('sha256', $path) !== $evidence['sha256']) {
                throw new \DomainException('The live Composer manifest or lockfile differs from the backup.');
            }
        }
        $snapshot = new DependencySnapshot();
        try {
            $snapshot->assertMatchesLive(base_path('vendor'), $backup);
        } catch (\Throwable) {
            throw new \DomainException('The verified backup inventory or live dependencies differ or cannot be read.');
        }
        try {
            $snapshot->captureRuntimePermissions(base_path(), $backup, $workspace);
        } catch (\RuntimeException $error) {
            if ($error->getMessage() !== 'Runtime dependency unsafe mode') {
                throw new \DomainException(BackupFailure::reason($error));
            }

            return hash('sha256', json_encode([
                $inventory['files'], $snapshot->liveDigest(base_path('vendor')),
            ], JSON_THROW_ON_ERROR));
        }

        throw new \DomainException('The original unsafe mode was not reproduced. Preserve the hold for independent recovery review.');
    }
}
