<?php
// Standalone regression test: real filesystem and locks, fake database and logging boundaries.
namespace Illuminate\Support\Facades {
    final class Log {
        public static array $events = [];
        public static function notice($message,$context) { self::$events[] = ['notice',$message,$context]; }
        public static function warning($message,$context) { self::$events[] = ['warning',$message,$context]; }
    }
}
namespace Simplydigital\SecurityAuditor\Models {
    final class Remediation {
        public static ?string $status = null;
        private array $statuses = [];
        public static function query(): self { return new self(); }
        public function whereIn($column,$statuses): self {
            if ($column !== 'status') throw new \RuntimeException('Unexpected query');
            $this->statuses = $statuses;
            return $this;
        }
        public function exists(): bool { return in_array(self::$status,$this->statuses,true); }
    }
}
namespace Simplydigital\SecurityAuditor\Reporting {
    final class RetirementBackups {
        public static function protectedIds(): array { return []; }
    }
}
namespace {
    use Simplydigital\SecurityAuditor\Reporting\{BackupDeletion,BackupInventory,DependencySnapshot,DeploymentLock};
    use Simplydigital\SecurityAuditor\Models\Remediation;
    use Illuminate\Support\Facades\Log;
    foreach (['WorkerPermissions','ComposerPathLinks','DependencySnapshot','BackupInventory','DeploymentLock','BackupDeletion'] as $class) require_once __DIR__.'/../src/Reporting/'.$class.'.php';
    if (!function_exists('posix_geteuid') || posix_geteuid() === 0) {
        fwrite(STDERR,"Run as a non-root POSIX user.\n"); exit(1);
    }
    $fixture = realpath(sys_get_temp_dir()).'/security-deletion-'.bin2hex(random_bytes(16));
    if (!mkdir($fixture,0700)) throw new RuntimeException('Cannot create fixture');
    function storage_path(string $path): string { global $fixture; return $fixture.'/'.$path; }
    $root = storage_path('app/security-auditor/backups');
    $count = 0;
    $check = function(bool $ok,string $label) use (&$count): void {
        if (!$ok) throw new RuntimeException('FAIL: '.$label);
        ++$count; echo "PASS: $label\n";
    };
    $make = function(string $id,bool $full = true) use ($root,$fixture): void {
        $dir = $root.'/'.$id;
        mkdir($dir,0700);
        file_put_contents($dir.'/composer.json','{}');
        file_put_contents($dir.'/composer.lock','{"packages":[]}');
        file_put_contents($dir.'/checksums.json',json_encode([
            'composer.json'=>hash_file('sha256',$dir.'/composer.json'),
            'composer.lock'=>hash_file('sha256',$dir.'/composer.lock'),
        ]));
        if ($full) (new DependencySnapshot())->create($fixture.'/source',$dir);
    };
    $delete = new BackupDeletion();
    $protected = 'Protected: no other verified full dependency backup remains.';
    $actor = 'user:fixture';
    try {
        mkdir($root,0700,true);
        mkdir($fixture.'/source',0700);
        file_put_contents($fixture.'/source/file.php','original');
        file_put_contents(DeploymentLock::path(),'');
        chmod(DeploymentLock::path(),0600);
        $make('first'); $make('second'); $make('legacy',false);
        $check((new BackupInventory())->inspect($root,'first')['status']==='verified','manifest verification');
        (new DependencySnapshot())->verify($root.'/first');
        $check($delete->delete('legacy',$actor)==='Backup deleted: legacy' && !file_exists($root.'/legacy'),'legacy deletion');
        $check($delete->delete('second',$actor)==='Backup deleted: second' && !file_exists($root.'/second'),'redundant full backup deletion');
        $check($delete->delete('first',$actor)===$protected && is_dir($root.'/first'),'last backup refused');
        $make('corrupt');
        file_put_contents($root.'/corrupt/vendor/file.php','corrupt!');
        $check($delete->delete('first',$actor)===$protected && is_dir($root.'/first'),'corrupted snapshot cannot qualify');
        $make('manifest-only',false);
        $check($delete->delete('first',$actor)===$protected,'manifest-only backup cannot qualify');
        $make('bad-manifest');
        file_put_contents($root.'/bad-manifest/composer.json','{"changed":true}');
        $check($delete->delete('first',$actor)===$protected,'manifest mismatch cannot qualify');
        foreach (['queued','running','interrupted','recovery_failed'] as $status) {
            Remediation::$status = $status;
            $check(str_starts_with($delete->delete('first',$actor,true),'Resolve pending') && is_dir($root.'/first'),'override blocked for '.$status);
        }
        Remediation::$status = null;
        $lock = new DeploymentLock();
        if (!$lock->acquire(DeploymentLock::path())) throw new RuntimeException('Fixture lock unavailable');
        try {
            $check($delete->delete('first',$actor,true)==='Deployment lock occupied.','override blocked by lock');
        } finally { $lock->release(); }
        $check($delete->delete('../source',$actor,true)==='Unsafe backup selection or permissions.' && is_file($fixture.'/source/file.php'),'path traversal refused');
        symlink($fixture.'/source',$root.'/alias');
        $check($delete->delete('alias',$actor,true)==='Backup missing or unsafe.' && is_file($fixture.'/source/file.php'),'symlink backup refused');
        unlink($root.'/alias');
        symlink($fixture.'/source/file.php',$root.'/first/link');
        $check($delete->delete('first',$actor,true)==='Unsafe backup entry.' && is_file($root.'/first/composer.json'),'nested symlink refused before mutation');
        unlink($root.'/first/link');
        $check($delete->delete('first',$actor,true)==='Backup deleted: first' && !file_exists($root.'/first'),'explicit last recovery override');
        $check(in_array(['warning','Security auditor last recovery backup deletion authorized',['backup_id'=>'first','actor'=>$actor]],Log::$events,true),'override warning logged with actor');
        $check(in_array(['notice','Security auditor backup deleted',['backup_id'=>'first','actor'=>$actor]],Log::$events,true),'completion logged with actor');
        foreach (['corrupt','manifest-only','bad-manifest'] as $id) $check($delete->delete($id,$actor,true)==='Backup deleted: '.$id,'override removes '.$id);
        $check((new BackupInventory())->ids($root)===[],'empty inventory permitted');
    } finally {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            if ($entry->isLink() || !$entry->isDir()) unlink($entry->getPathname());
            else rmdir($entry->getPathname());
        }
        rmdir($fixture);
    }
    echo "$count backup deletion regression checks passed\n";
}
