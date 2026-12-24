<?php
namespace Simplydigital\SecurityAuditor\Livewire;

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Simplydigital\SecurityAuditor\Reporting\{BackupInventory, HistoryPersistenceFailure, RemediationHistorySchema};
use Simplydigital\SecurityAuditor\Models\Remediation;

final class BackupManagement extends Component
{
    public string $search = '';
    public int $page = 1;
    private function authorizeAccess(): void {
        abort_unless(config('security-auditor.web_enabled') && auth()->check(),403);
        Gate::authorize('run-security-audit');
        Gate::authorize('run-security-remediation');
    }
    public function boot(): void { $this->authorizeAccess(); }
    public bool $retentionEnabled = false;
    public string $retentionAge = '30';
    public string $retentionCount = '10';
    public string $retentionMiB = '2048';
    public string $retentionMinimum = '2';
    #[\Livewire\Attributes\Locked]
    public array $retentionPlan = [];
    #[\Livewire\Attributes\Locked]
    public string $retentionMessage = '';

    private function authorizeRetention(): void
    {
        $this->authorizeAccess();
        Gate::authorize('run-security-rollback');
        abort_unless(!app()->environment('production') && config('security-auditor.remediation.enabled'),403);
    }

    public function mount(): void
    {
        if (Gate::allows('run-security-rollback') && !app()->environment('production') && config('security-auditor.remediation.enabled')) {
            $this->loadRetention();
        }
    }

    private function loadRetention(): void
    {
        $policy = \Simplydigital\SecurityAuditor\Models\RetentionSettings::policy();
        $this->retentionEnabled = $policy->enabled;
        $this->retentionAge = (string)$policy->maxAgeDays;
        $this->retentionCount = (string)$policy->maxCount;
        $this->retentionMiB = (string)intdiv($policy->maxBytes,1048576);
        $this->retentionMinimum = (string)$policy->minVerified;
    }

    private function retentionPolicy(): \Simplydigital\SecurityAuditor\Reporting\RetentionPolicy
    {
        $this->validate([
            'retentionEnabled'=>'boolean',
            'retentionAge'=>'required|integer|min:1|max:36500',
            'retentionCount'=>'required|integer|min:1|max:10000',
            'retentionMiB'=>'required|integer|min:1|max:1048576',
            'retentionMinimum'=>'required|integer|min:1|lte:retentionCount',
        ]);
        return new \Simplydigital\SecurityAuditor\Reporting\RetentionPolicy($this->retentionEnabled,(int)$this->retentionAge,(int)$this->retentionCount,(int)$this->retentionMiB*1048576,(int)$this->retentionMinimum);
    }

    public function updated($property): void
    {
        if (in_array($property,['retentionEnabled','retentionAge','retentionCount','retentionMiB','retentionMinimum'],true)) {
            $this->retentionPlan = [];
            $this->retentionMessage = '';
        }
    }

    public function saveRetention(): void
    {
        $this->authorizeRetention();
        $this->retentionPlan = [];
        $this->retentionMessage = '';
        $policy = $this->retentionPolicy();
        $lock = new \Simplydigital\SecurityAuditor\Reporting\DeploymentLock();
        try {
            if (!$lock->acquire(\Simplydigital\SecurityAuditor\Reporting\DeploymentLock::path())) {
                $this->retentionMessage = 'Deployment lock occupied; settings not saved.';
                return;
            }
            \Simplydigital\SecurityAuditor\Models\RetentionSettings::store($policy);
            $this->retentionMessage = 'Retention settings saved.';
            \Illuminate\Support\Facades\Log::notice('Security auditor retention settings saved',['actor'=>'user:'.auth()->id(),'policy'=>$policy->toArray()]);
        } catch (\Throwable) {
            $this->retentionMessage = 'Settings save or audit logging failed; reload to check persisted settings.';
        } finally { $lock->release(); }
    }

    public function previewRetention(): void
    {
        $this->authorizeRetention();
        $this->retentionPlan = [];
        $this->retentionMessage = '';
        $policy = $this->retentionPolicy();
        try {
            $this->retentionPlan = (new \Simplydigital\SecurityAuditor\Reporting\RetentionPreview())->run($policy);
            $this->retentionMessage = 'Preview of form values only; no backups deleted.';
        } catch (\Throwable) {
            $this->retentionMessage = 'Preview unavailable. Check backup permissions, deployment lock and recovery history.';
        }
    }

    public function updatedSearch(): void { $this->page = 1; }
    #[\Livewire\Attributes\Locked]
    public array $preview = [];
    #[\Livewire\Attributes\Locked]
    public ?string $rollbackId = null;

    #[\Livewire\Attributes\Locked]
    public array $verification = [];

    #[\Livewire\Attributes\Locked]
    public string $deletionMessage = '';

    #[\Livewire\Attributes\Locked]
    public ?string $protectedDeletionId = null;

    public function deleteBackup(string $id): void
    {
        $this->protectedDeletionId = null;
        $this->performDeletion($id,false);
        if ($this->deletionMessage === 'Protected: no other verified full dependency backup remains.') $this->protectedDeletionId = $id;
    }

    public function cancelProtectedDeletion(): void
    {
        $this->authorizeAccess();
        $this->protectedDeletionId = null;
        $this->deletionMessage = 'Deletion cancelled.';
    }

    public function confirmProtectedDeletion(): void
    {
        $this->authorizeAccess();
        abort_unless($this->protectedDeletionId !== null,422);
        $id = $this->protectedDeletionId;
        $this->protectedDeletionId = null;
        $this->performDeletion($id,true);
    }

    private function performDeletion(string $id, bool $override): void
    {
        $this->authorizeAccess();
        Gate::authorize('run-security-rollback');
        abort_unless(!app()->environment('production') && config('security-auditor.remediation.enabled'),403);
        abort_unless(preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$id),422);
        $this->preview = [];
        $this->verification = [];
        $this->deletionMessage = app(\Simplydigital\SecurityAuditor\Reporting\BackupDeletion::class)->delete($id,'user:'.auth()->id(),$override);
    }

    public function verifyBackup(string $id): void
    {
        $this->authorizeAccess();
        abort_unless(preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$id),422);
        $result = (new \Simplydigital\SecurityAuditor\Reporting\BackupVerificationService())->run($id,'user:'.auth()->id());
        $result['status'] = \Simplydigital\SecurityAuditor\Reporting\BackupVerificationService::label($result['status']);
        $this->verification = $result;
    }

    private function authorizeRollback(): void {
        $this->authorizeAccess();
        Gate::authorize('run-security-rollback');
        abort_unless((new \Simplydigital\SecurityAuditor\Authorization\RollbackAuthorization())->allows(auth()->user()),403);
    }

    public function previewRollback(string $id): void {
        $this->authorizeRollback();
        $this->preview = [];
        $root = storage_path('app/security-auditor/backups');
        $row = app(BackupInventory::class)->inspect($root,$id);
        abort_unless(($row['status'] ?? null) === 'verified', 422, 'Backup evidence is missing or incomplete. Verify the retained backup before previewing rollback.');
        $fingerprint = \Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint();
        $changes = \Simplydigital\SecurityAuditor\Reporting\RemediationSnapshot::changes(
            \Simplydigital\SecurityAuditor\Reporting\RemediationSnapshot::versions(base_path('composer.lock')),
            \Simplydigital\SecurityAuditor\Reporting\RemediationSnapshot::versions($root.'/'.$id.'/composer.lock')
        );
        $this->preview = ['id'=>$id,'fingerprint'=>$fingerprint,'digests'=>array_column($row['files'],'sha256'),'changes'=>$changes,'user'=>(string)auth()->id(),'expires'=>time()+300];
    }

    public function applyRollback(): void {
        $this->authorizeRollback();
        abort_unless($this->preview && ($this->preview['user'] ?? null) === (string)auth()->id()
            && ($this->preview['expires'] ?? 0) >= time()
            && ($this->preview['fingerprint'] ?? null) === \Simplydigital\SecurityAuditor\Jobs\RemediateComposer::fingerprint(),422,'Run a fresh rollback preview.');
        $connection = config('security-auditor.remediation.connection','database');
        abort_unless(in_array(config('queue.connections.'.$connection.'.driver'),['database','redis'],true) && (int)config('queue.connections.'.$connection.'.retry_after') > 1900,422);
        if (app()->environment('production') && !RemediationHistorySchema::compatible()) {
            $this->addError('rollback', RemediationHistorySchema::HINT);
            return;
        }
        $id = (string) \Illuminate\Support\Str::uuid();
        $user = (string) auth()->id();
        $p = $this->preview;
        try {
            Remediation::enqueue($id,$user,'composer-rollback',$p['id']);
        } catch (\Throwable) {
            $this->addError('rollback', 'Cannot submit rollback. Check history for unresolved work and verify the database with security:doctor.');
            return;
        }
        $this->preview = [];
        $this->rollbackId = $id;
        try {
            $job = new \Simplydigital\SecurityAuditor\Jobs\RollbackComposer($id,$user,$p['id'],$p['fingerprint'],$p['digests']);
            \Illuminate\Support\Facades\Bus::dispatch($job->onConnection($connection)->onQueue('security-remediation'));
        } catch (\Throwable) {
            try {
                Remediation::finish($id,'dispatch_failed','Rollback dispatch failed.');
                $this->addError('rollback', 'Rollback queue submission failed. Verify the dedicated queue and history.');
            } catch (HistoryPersistenceFailure) {
                $this->addError('rollback', HistoryPersistenceFailure::MESSAGE);
            }
        }
    }

    public function render() {
        $this->authorizeAccess();
        $inventory = app(BackupInventory::class);
        $root = storage_path('app/security-auditor/backups');
        $allIds = $inventory->ids($root);
        $storage = [];
        foreach ($allIds as $id) $storage[$id] = $inventory->storageDetails($root,$id);
        $totalBytes = array_sum(array_column($storage,'total_bytes'));
        $unknownSizes = count(array_filter($storage,fn($row)=>$row['total_bytes'] === null));
        $ids = array_values(array_filter($allIds,fn($id)=>str_contains($id,substr(trim($this->search),0,96))));
        $pages = max(1,(int)ceil(count($ids)/15));
        $page = max(1,min($pages,$this->page));
        $rows = [];
        foreach (array_slice($ids,($page-1)*15,15) as $id) {
            $row = $inventory->inspect($root,$id);
            if ($row) $rows[] = array_merge($row,$storage[$id]);
        }
        $history = Remediation::query()->whereIn('backup_id',array_column($rows,'id'))->get()->keyBy('backup_id');
        $verificationRecords = \Simplydigital\SecurityAuditor\Models\BackupVerification::query()->whereIn('backup_id',array_column($rows,'id'))->get()->keyBy('backup_id');
        return view('security-auditor::livewire.backups',['verificationRecords'=>$verificationRecords,'totalBackups'=>count($allIds),'totalBytes'=>$totalBytes,'unknownSizes'=>$unknownSizes,'rows'=>$rows,'history'=>$history,'page'=>$page,'pages'=>$pages,'rollback'=>$this->rollbackId ? Remediation::query()->find($this->rollbackId) : null]);
    }
}
