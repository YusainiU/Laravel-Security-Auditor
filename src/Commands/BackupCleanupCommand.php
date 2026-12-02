<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Models\RetentionSettings;
use Simplydigital\SecurityAuditor\Reporting\{BackupDeletion,RetentionPreview};

final class BackupCleanupCommand extends Command
{
    protected $signature = 'security:backup-cleanup {--apply : Execute enabled retention policy}';
    protected $description = 'Preview or apply backup retention without recovery overrides';

    public function handle(): int
    {
        try {
            $policy = RetentionSettings::policy();
            if ($this->option('apply') && app()->environment('production')) {
                $this->error('Production cleanup is not enabled.'); return 1;
            }
            if ($this->option('apply') && !$policy->enabled) {
                $this->info('Automatic retention disabled; no changes.'); return 0;
            }
            $plan = (new RetentionPreview())->run($policy);
            $this->table(['Backup','Logical bytes','Reasons'],array_map(fn($row)=>[$row['id'],$row['bytes'],implode(', ',$row['reasons'])],$plan['candidates']));
            $this->line('Projected reclaimed bytes: '.$plan['reclaim_bytes']);
            $this->line('Projected verified backups: '.$plan['remaining_verified']);
            $this->line('Protected: '.implode(', ',$plan['protected']));
            if (!$plan['targets_met']) $this->warn('Retention targets may remain unmet.');
            if (!$this->option('apply')) { $this->info('Dry run; no backups deleted.'); return 0; }
            foreach ($plan['candidates'] as $row) {
                $id = $row['id'];
                $result = (new BackupDeletion())->delete($id,'retention:cli',false,$policy);
                if ($result !== 'Backup deleted: '.$id) { $this->error($result); return 1; }
                $this->info($result);
            }
            return 0;
        } catch (\Throwable) {
            $this->error('Retention cleanup unavailable. Inspect settings, inventory, deployment lock and recovery history.');
            return 1;
        }
    }
}
