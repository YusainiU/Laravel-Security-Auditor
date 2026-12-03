<?php
namespace Simplydigital\SecurityAuditor\Reporting;

/**
 * Caller must hold the deployment lock throughout. This marker is evidence,
 * not authorization to restore files or clear an interrupted transaction.
 */
final class LiveRecoveryState
{
    private string $path;

    public function __construct(private string $workspace,private string $app)
    {
        clearstatcache(true);
        $uid=function_exists('posix_geteuid')?posix_geteuid():null;
        if (!$uid || !WorkerPermissions::privateDirectory($workspace,$uid)
            || realpath($workspace)!==$workspace || realpath($app)!==$app
            || !WorkerPermissions::safePath($app) || !is_dir($app)) {
            throw new \RuntimeException('Unsafe live recovery workspace');
        }
        $this->path=$workspace.'/pending.json';
    }

    public function assertClear(): void
    {
        clearstatcache(true);
        if (file_exists($this->path) || is_link($this->path)) {
            throw new \RuntimeException('Unresolved live recovery marker; manual review required');
        }
    }

    public function begin(string $id,string $backup): void
    {
        $this->assertClear();
        foreach ([$id,$backup] as $value) {
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,95}$/D',$value)) throw new \RuntimeException('Invalid recovery identifier');
        }
        $identity=stat($this->app);
        if (!$identity) throw new \RuntimeException('Application identity unavailable');
        $data=json_encode(['version'=>1,'id'=>$id,'backup'=>$backup,'app'=>$this->app,
            'device'=>$identity['dev'],'inode'=>$identity['ino'],'created_at'=>gmdate('c')],JSON_THROW_ON_ERROR)."\n";
        $handle=fopen($this->path,'xb');
        if (!$handle) throw new \RuntimeException('Cannot create recovery marker');
        try {
            if (!chmod($this->path,0600) || fwrite($handle,$data)!==strlen($data)
                || !fflush($handle) || !fsync($handle)) throw new \RuntimeException('Cannot persist recovery marker');
        } finally { fclose($handle); }
    }

    public function read(string $id): array
    {
        clearstatcache(true);
        if (!WorkerPermissions::safePath($this->path) || !is_file($this->path)
            || fileowner($this->path)!==posix_geteuid() || (fileperms($this->path)&0077)!==0
            || filesize($this->path)>8192 || stat($this->path)['nlink']!==1) throw new \RuntimeException('Unsafe recovery marker');
        $data=json_decode(file_get_contents($this->path),true,512,JSON_THROW_ON_ERROR);
        $identity=stat($this->app);
        if (!$identity || ($data['version']??null)!==1 || ($data['id']??null)!==$id
            || ($data['app']??null)!==$this->app || ($data['device']??null)!==$identity['dev']
            || ($data['inode']??null)!==$identity['ino']) throw new \RuntimeException('Recovery marker identity mismatch');
        if (!is_string($data['backup']??null) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,95}$/D',$data['backup'])) throw new \RuntimeException('Invalid backup identifier');
        return $data;
    }

    public function complete(string $id): void
    {
        $this->read($id);
        if (!unlink($this->path)) throw new \RuntimeException('Cannot clear recovery marker');
    }
}
