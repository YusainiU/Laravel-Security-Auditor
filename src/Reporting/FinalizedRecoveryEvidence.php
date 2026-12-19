<?php
namespace Simplydigital\SecurityAuditor\Reporting;

/** Read-only evidence check. Caller must hold deployment lock and quiesce application. */
final class FinalizedRecoveryEvidence
{
    public function verify(string $app, string $root, string $id, bool $pending = false): array
    {
        if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $id)) {
            throw new \RuntimeException('Invalid operation identifier');
        }
        $workspace = $root.'/live-recovery';
        $state = new LiveRecoveryState($workspace, $app);
        if (!$pending) {
            $state->assertClear();
        }
        $uid = posix_geteuid();
        $dir = $workspace.'/transaction-'.$id;
        $backup = $root.'/backups/'.$id;
        $path = $dir.'/plan.json';
        if (!WorkerPermissions::privateDirectory($dir, $uid)
            || !WorkerPermissions::privateDirectory($backup, $uid)
            || !WorkerPermissions::safePath($path) || !is_file($path)
            || fileowner($path) !== $uid || (fileperms($path)&0077) !== 0
            || stat($path)['nlink'] !== 1 || filesize($path) > 1048576) {
            throw new \RuntimeException('Unsafe or missing recovery evidence');
        }
        $plan = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $marker = $plan['marker'] ?? [];
        $identity = stat($app);
        if (($marker['version'] ?? null) !== 1 || ($marker['id'] ?? null) !== $id
            || ($marker['backup'] ?? null) !== $id || ($marker['app'] ?? null) !== $app
            || ($marker['device'] ?? null) !== $identity['dev']
            || ($marker['inode'] ?? null) !== $identity['ino']) {
            throw new \RuntimeException('Recovery evidence identity mismatch');
        }
        if ($pending && $state->read($id) !== $marker) {
            throw new \RuntimeException('Pending marker differs from the recovery plan');
        }
        if (((new BackupInventory())->inspect($root.'/backups', $id)['status'] ?? null) !== 'verified') {
            throw new \RuntimeException('Recovery backup verification failed');
        }
        $result = (new LiveDependencyRestore())->restore($app, $workspace, $backup, $marker, true);
        return ['operation'=>$id, 'backup'=>$id, 'status'=>'verified_restored_snapshot',
            'live_changed'=>$result['live_changed'], 'preserved'=>$result['preserved']];
    }
}
