<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\BackupInventory;
use Simplydigital\SecurityAuditor\Reporting\DependencySnapshot;
use Simplydigital\SecurityAuditor\Reporting\DeploymentLock;
use Simplydigital\SecurityAuditor\Reporting\WorkerPermissions;

final class BackupCreateCommand extends Command
{
    protected $signature = 'security:backup-create';
    protected $description = 'Create and verify a dependency backup without changing dependencies';

    public function handle(): int
    {
        $root = storage_path('app/security-auditor/backups');
        $lock = new DeploymentLock();
        $id = 'manual-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(8));
        $stage = $root.'/.partial-'.$id;
        try {
            $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
            if (!$uid || !WorkerPermissions::privateDirectory($root,$uid)) throw new \RuntimeException('Backup root must be private and owned by the non-root operator');
            if (!$lock->acquire(DeploymentLock::path())) throw new \RuntimeException('Deployment lock occupied');
            if (!mkdir($stage,0700)) throw new \RuntimeException('Cannot create staging directory');
            $hashes = [];
            foreach (['composer.json','composer.lock'] as $name) {
                $source = base_path($name);
                if (!WorkerPermissions::safePath($source) || !is_file($source) || filesize($source)>33554432) throw new \RuntimeException('Unsafe Composer manifest');
                $raw = file_get_contents($source);
                if ($raw === false) throw new \RuntimeException('Cannot read manifest');
                $data = json_decode($raw,true,512,JSON_THROW_ON_ERROR);
                if (!is_array($data) || ($name === 'composer.lock' && !is_array($data['packages'] ?? null))) throw new \RuntimeException('Invalid Composer manifest');
                if (file_put_contents($stage.'/'.$name,$raw,LOCK_EX)!==strlen($raw) || !chmod($stage.'/'.$name,0600)) throw new \RuntimeException('Cannot save manifest');
                $hashes[$name] = hash('sha256',$raw);
            }
            $json = json_encode($hashes,JSON_THROW_ON_ERROR);
            if (file_put_contents($stage.'/checksums.json',$json,LOCK_EX)!==strlen($json) || !chmod($stage.'/checksums.json',0600)) throw new \RuntimeException('Cannot save checksums');
            (new DependencySnapshot())->create(base_path('vendor'),$stage);
            foreach ($hashes as $name=>$hash) {
                if (!WorkerPermissions::safePath(base_path($name)) || hash_file('sha256',base_path($name)) !== $hash || hash_file('sha256',$stage.'/'.$name) !== $hash) throw new \RuntimeException('Manifest changed during backup');
            }
            if (file_exists($root.'/'.$id) || is_link($root.'/'.$id) || !rename($stage,$root.'/'.$id)) throw new \RuntimeException('Cannot publish backup');
            if ((new BackupInventory())->inspect($root,$id)['status'] !== 'verified') throw new \RuntimeException('Manifest verification failed');
            $this->info('Backup created and verified: '.$id);
            return 0;
        } catch (\Throwable $e) {
            $this->error(\Simplydigital\SecurityAuditor\Reporting\BackupFailure::message($e));
            if (is_dir($stage) && !is_link($stage)) $this->warn('Partial backup retained for private inspection; it is not a verified backup.');
            return 1;
        } finally {
            $lock->release();
        }
    }
}
