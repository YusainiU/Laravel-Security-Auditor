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
    final class RetentionSettings {
        public static \Simplydigital\SecurityAuditor\Reporting\RetentionPolicy $current;
        public static function policy(): \Simplydigital\SecurityAuditor\Reporting\RetentionPolicy { return self::$current; }
    }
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
    use Simplydigital\SecurityAuditor\Models\{Remediation,RetentionSettings};
    use Simplydigital\SecurityAuditor\Reporting\{RetentionPolicy,RetentionPlanner,RetentionPreview};
    use Illuminate\Support\Facades\Log;
    foreach (['WorkerPermissions','ComposerPathLinks','DependencySnapshot','BackupInventory','DeploymentLock','BackupDeletion','RetentionPolicy','RetentionPlanner','RetentionPreview'] as $class) require_once __DIR__.'/../src/Reporting/'.$class.'.php';
    if (!function_exists('posix_geteuid') || posix_geteuid() === 0) {
        fwrite(STDERR,"Run as a non-root POSIX user.\n"); exit(1);
    }
    $fixture = realpath(sys_get_temp_dir()).'/security-deletion-'.bin2hex(random_bytes(16));
    if (!mkdir($fixture,0700)) throw new RuntimeException('Cannot create fixture');
    function storage_path(string $path): string { global $fixture; return $fixture.'/'.$path; }
    $production = false;
    function app(): object {
        return new class {
            public function environment(string $name): bool { return $name === 'production' && $GLOBALS['production']; }
        };
    }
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
    $actor = 'retention:fixture';
    $policy = new RetentionPolicy(true,30,3,2147483648,2);
    RetentionSettings::$current = $policy;
    $now = time();
    $row = fn($id,$days,$verified=true,$bytes=1048576)=>['id'=>$id,'modified'=>$now-$days*86400,'bytes'=>$bytes,'verified'=>$verified];
    $planner = new RetentionPlanner();
    $ids = fn($plan)=>array_column($plan['candidates'],'id');
    try {
        $plan = $planner->plan([$row('new',1),$row('old',40),$row('middle',2)],$policy,$now);
        $check($ids($plan)===['old'] && $plan['remaining_verified']===2,'age limit preserves two verified backups');
        $plan = $planner->plan([$row('d',1),$row('c',2),$row('b',3),$row('a',4)],$policy,$now);
        $check($ids($plan)===['a'] && $plan['candidates'][0]['reasons']===['count'],'count limit oldest first');
        $plan = $planner->plan([$row('a',1),$row('b',1),$row('c',1)],new RetentionPolicy(true,30,10,2097152,2),$now);
        $check($ids($plan)===['a'] && $plan['reclaim_bytes']===1048576 && $plan['remaining_bytes']===2097152,'storage limit and deterministic tie');
        $plan = $planner->plan([$row('a',40),$row('b',40)],$policy,$now);
        $check(!$plan['candidates'] && !$plan['targets_met'],'age target yields to recovery minimum');
        $plan = $planner->plan([$row('a',40),$row('legacy',40,false)],$policy,$now);
        $check(!$plan['candidates'],'below minimum blocks all cleanup');
        $plan = $planner->plan([$row('a',40),$row('b',1),$row('legacy',40,false)],$policy,$now);
        $check($ids($plan)===['legacy'],'legacy eligible when minimum preserved');
        $check(!$planner->plan([],new RetentionPolicy(),$now)['enabled'],'disabled preview remains read only');
        foreach ([[0,10,1048576,2],[30,1,1048576,2],[30,10,0,2],[30,10,1048576,0]] as $args) {
            $rejected=false;
            try { new RetentionPolicy(true,...$args); } catch (InvalidArgumentException) { $rejected=true; }
            $check($rejected,'invalid policy '.implode(',',$args));
        }
        $rejected=false;
        try { $planner->plan([$row('a',1),$row('a',2)],$policy,$now); } catch (InvalidArgumentException) { $rejected=true; }
        $check($rejected,'duplicate inventory rejected');
        mkdir($root,0700,true);
        mkdir($fixture.'/source',0700);
        file_put_contents($fixture.'/source/file.php','original');
        file_put_contents(DeploymentLock::path(),'');
        chmod(DeploymentLock::path(),0600);
        foreach (['old','keep-a','keep-b','legacy','corrupt'] as $id) $make($id,$id!=='legacy');
        file_put_contents($root.'/corrupt/vendor/file.php','corrupt!');
        foreach (['old'=>50,'legacy'=>45,'corrupt'=>40,'keep-a'=>2,'keep-b'=>1] as $id=>$days) touch($root.'/'.$id,$now-$days*86400);
        clearstatcache(true);
        $preview = new RetentionPreview();
        $plan = $preview->run($policy);
        $check($ids($plan)===['old','legacy','corrupt'] && $plan['remaining_verified']===2,'real snapshot preview excludes corruption from recovery count');
        $check(count((new BackupInventory())->ids($root))===5,'preview does not delete');
        RetentionSettings::$current = new RetentionPolicy();
        $check($delete->delete('old',$actor,false,$policy)==='Retention policy disabled or changed.','disabled policy refuses execution');
        RetentionSettings::$current = new RetentionPolicy(true,60,3,2147483648,2);
        $check($delete->delete('old',$actor,false,$policy)==='Retention policy disabled or changed.','stale policy refused');
        RetentionSettings::$current = $policy;
        $production=true;
        $check($delete->delete('old',$actor,false,$policy)==='Automatic cleanup refused.','production refused');
        $production=false;
        $check($delete->delete('old',$actor,true,$policy)==='Automatic cleanup refused.','automatic override refused');
        foreach (['queued','running','interrupted','recovery_failed'] as $status) {
            Remediation::$status=$status;
            $check($delete->delete('old',$actor,false,$policy)!=='Backup deleted: old' && is_dir($root.'/old'),'retention blocked for '.$status);
        }
        Remediation::$status=null;
        $lock=new DeploymentLock();
        if (!$lock->acquire(DeploymentLock::path())) throw new RuntimeException('Fixture lock unavailable');
        try { $check($delete->delete('old',$actor,false,$policy)==='Deployment lock occupied.','retention lock contention'); }
        finally { $lock->release(); }
        $check($delete->delete('keep-a',$actor,false,$policy)==='Backup no longer eligible for retention.','ineligible backup refused');
        foreach ($plan['candidates'] as $candidate) {
            $id=$candidate['id'];
            $check($delete->delete($id,$actor,false,$policy)==='Backup deleted: '.$id && !file_exists($root.'/'.$id),'automatic deletion '.$id);
        }
        $check($preview->run($policy)['remaining_verified']===2 && count((new BackupInventory())->ids($root))===2,'two verified recovery backups remain');
        touch($root.'/keep-a',$now-50*86400);
        clearstatcache(true);
        $check($delete->delete('keep-a',$actor,false,$policy)==='Backup no longer eligible for retention.','aged recovery backup protected');
        $check(in_array(['notice','Security auditor backup deleted',['backup_id'=>'old','actor'=>$actor]],Log::$events,true),'retention actor logged');
        $check(!array_filter(Log::$events,fn($event)=>$event[0]==='warning'),'no override warning during automatic cleanup');
    } finally {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            if ($entry->isLink() || !$entry->isDir()) unlink($entry->getPathname());
            else rmdir($entry->getPathname());
        }
        rmdir($fixture);
    }
    echo "$count retention regression checks passed\n";
}
