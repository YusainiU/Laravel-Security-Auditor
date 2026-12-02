<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\BackupDeletion;

final class BackupDeleteCommand extends Command
{
    protected $signature = 'security:backup-delete {id}';
    protected $description = 'Delete one backup after confirmation and recovery protection checks';

    public function handle(): int
    {
        $id = $this->argument('id');
        if (!is_string($id) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$id)) return 1;
        if (!$this->input->isInteractive() || !$this->confirm('Permanently delete backup '.$id.'? This cannot be undone.')) return 1;
        $result = app(BackupDeletion::class)->delete($id,'cli:'.(function_exists('posix_geteuid') ? posix_geteuid() : 'unknown'));
        if ($result === 'Protected: no other verified full dependency backup remains.' && $this->confirm('WARNING: No verified recovery backup will remain. Permanently delete anyway?', false)) {
            $result = app(BackupDeletion::class)->delete($id,'cli:'.(function_exists('posix_geteuid') ? posix_geteuid() : 'unknown'),true);
        }
        if ($result === 'Backup deleted: '.$id) { $this->info($result); return 0; }
        $this->error($result);
        return 1;
    }
}
