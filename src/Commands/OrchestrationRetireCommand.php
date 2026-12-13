<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, DB};
use Simplydigital\SecurityAuditor\Jobs\RemediateComposer;
use Simplydigital\SecurityAuditor\Reporting\{
    ApprovedOrchestrationPayload, BackupInventory, DependencySnapshot, DeploymentLock, HostQuiescenceProtocol, LiveRecoveryState,
    MaintenanceIdentity, OrchestrationQueueSettlement, OrchestrationServiceIdentity, RetirementApproval, RetirementReviewKey, WorkerPermissions
};

final class OrchestrationRetireCommand extends Command
{
    protected $signature = 'security:orchestration-retire {operation} {revision} {baseline}
        {--inspect} {--approval=} {--signature=} {--confirm-quiesced} {--confirm-retirement}';
    protected $description = 'Review or retire a legacy operation without releasing admission or maintenance';

    public function handle(): int
    {
        $lock = new DeploymentLock();
        $submission = null;
        try {
            $id = (string) $this->argument('operation');
            $revision = (string) $this->argument('revision');
            $baseline = (string) $this->argument('baseline');
            $inspect = $this->option('inspect');
            $approval = (string) $this->option('approval');
            $signature = (string) $this->option('signature');
            if (!$this->option('confirm-quiesced') || !$this->offline()
                || !HostQuiescenceProtocol::validOperationId($id) || $revision !== '8'
                || !preg_match('/^manual-[0-9]{8}-[0-9]{6}-[a-f0-9]{16}$/D', $baseline)
                || ($inspect ? ($this->option('confirm-retirement') || $approval !== '' || $signature !== '')
                             : (!$this->option('confirm-retirement') || $approval === '' || $signature === ''))
                || DB::connection()->transactionLevel() !== 0 || !$lock->acquire(DeploymentLock::path())) {
                throw new \RuntimeException();
            }
            $this->requireStorage();
            $maintenance = MaintenanceIdentity::capture(storage_path('framework/down'));
            $recovery = new LiveRecoveryState(storage_path('app/security-auditor/live-recovery'), base_path());
            $recovery->assertClear();
            $initial = $this->records($id);
            if (hash_equals($initial['operation']->maintenance_digest, $maintenance)) {
                throw new \RuntimeException('Original maintenance is still present.');
            }
            $files = $this->snapshots($initial['operation']->remediation_id, $baseline);
            $prior = ApprovedOrchestrationPayload::decode($initial['operation']->approved_payload);
            if ($prior->expiresAt >= time() || $prior->fingerprint !== $files['original']['fingerprint']) {
                throw new \RuntimeException();
            }
            // A database lock owner read may use the transaction's earlier snapshot.
            // Bound the transaction independently of the cache driver's owner check.
            $deadline = hrtime(true) + 55_000_000_000;
            $submission = Cache::lock('security-auditor:submission', 60);
            if (!$submission->get()) {
                $submission = null;
                throw new \RuntimeException();
            }

            $digest = DB::transaction(function () use ($id, $baseline, $lock, $submission, $maintenance,
                $deadline, $recovery, $initial, $files, $inspect, $approval, $signature): string {
                $records = $this->records($id, true);
                if (json_encode($initial, JSON_THROW_ON_ERROR) !== json_encode($records, JSON_THROW_ON_ERROR)
                    || DB::table('security_auditor_retirements')->where('operation_id', $id)
                        ->orWhere('remediation_id', $records['operation']->remediation_id)
                        ->orWhere('baseline_id', $baseline)->exists()
                    || DB::table('security_auditor_orchestrations')->where('id', '<>', $id)
                        ->where(fn ($q) => $q->whereNotIn('state', ['completed','refused'])->orWhereNotNull('active_slot'))
                        ->lockForUpdate()->first()) throw new \RuntimeException();

                $op = $records['operation'];
                $key = RetirementReviewKey::publicKey();
                $evidence = json_encode([
                    'purpose'=>'retire-legacy-without-release-v1', 'application'=>base_path(),
                    'identity'=>[fileinode(base_path()), stat(base_path())['dev']], 'uid'=>posix_geteuid(),
                    'storage'=>$this->storageIdentity(), 'review_key'=>$key,
                    'maintenance'=>$maintenance, 'original'=>$records, 'baseline_id'=>$baseline, 'files'=>$files,
                ], JSON_THROW_ON_ERROR);
                $digest = hash('sha256', $evidence);
                if (!$inspect) {
                    RetirementApproval::verify($approval, $signature, $id, $digest, $key);
                }
                if ($files['live'] !== (new DependencySnapshot())->liveDigest(base_path('vendor'))
                    || $files['baseline']['fingerprint'] !== RemediateComposer::fingerprint()
                    || !(new OrchestrationQueueSettlement())->settled($op->remediation_id, $op->user_id)) {
                    throw new \RuntimeException();
                }
                if (!$inspect) {
                    // Append the full pre-transition evidence. Retain the slot, digests and ownership.
                    if (!DB::table('security_auditor_retirements')->insert([
                        'operation_id'=>$id, 'remediation_id'=>$op->remediation_id, 'baseline_id'=>$baseline,
                        'evidence'=>$evidence, 'approval'=>$approval, 'signature'=>$signature,
                        'review_key'=>$key, 'recorded_at'=>Carbon::now(),
                    ]) || DB::table('security_auditor_orchestrations')->where('id', $id)
                        ->where('revision', 8)->where('state', 'review_required')->where('active_slot', 1)
                        ->where('owns_maintenance', true)->where('host_release_intent', true)
                        ->update(['state'=>'retired','revision'=>9,'updated_at'=>Carbon::now()]) !== 1) {
                        throw new \RuntimeException();
                    }
                    RetirementApproval::verify($approval, $signature, $id, $digest, $key);
                }
                $recovery->assertClear();
                if (!$this->offline() || !MaintenanceIdentity::matches(storage_path('framework/down'), $maintenance)
                    || RetirementReviewKey::publicKey() !== $key || !$submission->isOwnedByCurrentProcess()
                    || !$lock->held(DeploymentLock::path()) || hrtime(true) >= $deadline) {
                    throw new \RuntimeException();
                }
                return $digest;
            });
            if ($inspect) {
                $this->line(json_encode(['operation'=>$id, 'revision'=>8, 'remediation'=>$initial['operation']->remediation_id,
                    'application'=>base_path(), 'baseline'=>$baseline, 'files'=>$files], JSON_THROW_ON_ERROR));
            }
            $this->info($inspect ? 'Retirement proposal SHA-256 '.$digest
                : 'Legacy operation retired. Host release remains unconfirmed and admission remains blocked.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Retirement refused. Review identity, signed evidence, backups and offline prerequisites.');
            return self::FAILURE;
        } finally {
            try { $submission?->release(); } finally { $lock->release(); }
        }
    }

    private function storageIdentity(): array
    {
        $db = DB::connection();
        if ($db->getDriverName() === 'sqlite') {
            $file = $db->selectFromWriteConnection('PRAGMA database_list')[0]->file;
            $stat = $file !== '' ? stat($file) : false;
            if (!$stat) throw new \RuntimeException('Persistent database required.');
            $identity = [$file, $stat['dev'], $stat['ino']];
        } else {
            $server = $db->isMaria() ? '@@server_id' : '@@server_uuid';
            $identity = $db->selectFromWriteConnection("SELECT DATABASE() AS db_name, $server AS server_id")[0];
        }
        return [$db->getDriverName(), $db->getTablePrefix(), $identity];
    }

    private function requireStorage(): void
    {
        $db = DB::connection();
        if (!$db->getSchemaBuilder()->hasColumn('security_auditor_retirements', 'recorded_at')) {
            throw new \RuntimeException('Incomplete retirement storage.');
        }
        $prefix = $db->getTablePrefix();
        if ($db->getDriverName() === 'sqlite') {
            $guards = $db->selectFromWriteConnection(
                "SELECT name FROM sqlite_master WHERE type = 'trigger' AND tbl_name = ? AND name IN (?, ?, ?)",
                [$prefix.'security_auditor_retirements', $prefix.'auditor_retirement_no_update',
                    $prefix.'auditor_retirement_no_delete', $prefix.'auditor_retirement_no_replace']);
            if (count($guards) !== 3) throw new \RuntimeException('Retirement triggers missing.');
            return;
        }
        if (!in_array($db->getDriverName(), ['mysql','mariadb'], true)) throw new \RuntimeException();
        $tables = array_map(fn ($name) => $prefix.'security_auditor_'.$name,
            ['orchestrations','remediations','retirements']);
        $engines = $db->selectFromWriteConnection(
            "SELECT ENGINE FROM information_schema.tables WHERE table_schema = DATABASE()
                AND table_name IN (?, ?, ?) AND ENGINE = 'InnoDB'", $tables);
        if (count($engines) !== 3) throw new \RuntimeException('Transactional storage required.');
    }

    private function offline(): bool
    {
        return app()->runningInConsole() && !app()->environment('production')
            && in_array(config('cache.stores.'.config('cache.default').'.driver'), ['database','redis','file','memcached'], true)
            && OrchestrationServiceIdentity::allowed() && config('app.maintenance.driver', 'file') === 'file'
            && app()->isDownForMaintenance() && PHP_OS_FAMILY === 'Linux';
    }

    private function records(string $id, bool $locked = false): array
    {
        $query = DB::table('security_auditor_orchestrations')->useWritePdo()->where('id', $id);
        $op = ($locked ? $query->lockForUpdate() : $query)->first();
        if (!$op || $op->id !== $id || $op->state !== 'review_required' || (string) $op->revision !== '8'
            || (string) $op->active_slot !== '1' || (string) $op->owns_maintenance !== '1' || (string) $op->host_release_intent !== '1'
            || !is_string($op->approved_payload) || !HostQuiescenceProtocol::validOperationId($op->remediation_id)
            || !is_string($op->user_id) || trim($op->user_id) === '' || !preg_match('/^[a-f0-9]{64}$/D', (string) $op->owner_digest)
            || !preg_match('/^[a-f0-9]{64}$/D', (string) $op->maintenance_digest)) throw new \RuntimeException();
        $query = DB::table('security_auditor_remediations')->useWritePdo()->where('id', $op->remediation_id);
        $history = ($locked ? $query->lockForUpdate() : $query)->first();
        if (!$history || $history->id !== $op->remediation_id || $history->user_id !== $op->user_id
            || $history->scanner !== 'composer-orchestrated' || $history->status !== 'completed'
            || $history->source_backup_id !== null || $history->backup_id !== $history->id
            || !$history->finished_at) throw new \RuntimeException();
        $tests = json_decode($history->verification, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($tests) || count($tests) !== 2) throw new \RuntimeException();
        foreach (['baseline','after'] as $phase) {
            if (($tests[$phase]['status'] ?? null) !== 'passed' || ($tests[$phase]['exit_code'] ?? null) !== 0
                || ($tests[$phase]['runner'] ?? null) !== 'phpunit') throw new \RuntimeException();
        }
        return ['operation'=>$op, 'history'=>$history];
    }

    private function snapshots(string $original, string $baseline): array
    {
        $root = storage_path('app/security-auditor/backups');
        $uid = posix_geteuid();
        $snapshot = new DependencySnapshot();
        if (!WorkerPermissions::privateDirectory($root, $uid)) throw new \RuntimeException();
        foreach (['original'=>$original,'baseline'=>$baseline] as $kind=>$id) {
            $path = $root.'/'.$id;
            $row = (new BackupInventory())->inspect($root, $id);
            if (!WorkerPermissions::privateDirectory($path, $uid) || ($row['status'] ?? null) !== 'verified') {
                throw new \RuntimeException();
            }
            if ($kind === 'original') $snapshot->verify($path);
            else $snapshot->assertMatchesLive(base_path('vendor'), $path);
            $files[$kind] = [
                'fingerprint'=>hash('sha256', $row['files']['composer.json']['sha256'].$row['files']['composer.lock']['sha256']),
                'inventory'=>hash_file('sha256', $path.'/vendor-inventory.json') ?: throw new \RuntimeException(),
            ];
        }
        // Bind the final live check to the verified inventory even if a writer ignores the lock.
        $raw = file_get_contents($root.'/'.$baseline.'/vendor-inventory.json');
        if ($raw === false || hash('sha256', $raw) !== $files['baseline']['inventory']) throw new \RuntimeException();
        $inventory = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $files['live'] = hash('sha256', json_encode([$inventory['entries'], $inventory['linked'] ?? []], JSON_THROW_ON_ERROR));
        return $files;
    }
}
