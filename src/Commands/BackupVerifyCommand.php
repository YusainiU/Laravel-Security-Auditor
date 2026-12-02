<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;

final class BackupVerifyCommand extends Command
{
    protected $signature = 'security:backup-verify {id}';
    protected $description = 'Verify Composer manifests and vendor snapshot without restoring files';

    public function handle(): int
    {
        $result = (new \Simplydigital\SecurityAuditor\Reporting\BackupVerificationService())->run((string)$this->argument('id'),'cli');
        $label = \Simplydigital\SecurityAuditor\Reporting\BackupVerificationService::label($result['status']);
        if (!$result['persisted']) {
            $this->error($label.'; verification record not saved.');
            return 1;
        }
        if ($result['status'] !== 'verified') {
            $this->error($label);
            return 1;
        }
        $this->info('Composer manifests and vendor snapshot verified.');
        return 0;
    }
}
