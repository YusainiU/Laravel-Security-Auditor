<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\BackupInventory;
use Simplydigital\SecurityAuditor\Reporting\DependencySnapshot;
use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;
use Simplydigital\SecurityAuditor\Reporting\WorkerPermissions;

final class BackupVerifyCommand extends Command
{
    protected $signature = 'security:backup-verify {id}';
    protected $description = 'Verify Composer manifests and vendor snapshot without restoring files';

    public function handle(): int
    {
        $id = $this->argument('id');
        $root = storage_path('app/security-auditor/backups');
        $lock = new DeploymentLock();
        try {
            if (!$lock->acquire(DeploymentLock::path())) {
                $this->error('Deployment lock occupied.');
                return 1;
            }
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$id)
                || !WorkerPermissions::safePath($root.'/'.$id)
                || (new BackupInventory())->inspect($root,$id)['status'] !== 'verified') {
                $this->error('Manifest backup missing or invalid.');
                return 1;
            }
            (new DependencySnapshot())->verify($root.'/'.$id);
            $this->info('Composer manifests and vendor snapshot verified.');
            return 0;
        } catch (\Throwable) {
            $this->error('Full snapshot verification failed or unavailable. Legacy manifest-only backups cannot pass this check.');
            return 1;
        } finally {
            $lock->release();
        }
    }
}
