<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\InstallationDoctor;

final class DoctorCommand extends Command
{
    protected $signature = 'security:doctor';
    protected $description = 'Inspect Security Auditor installation without modifying dependencies or infrastructure';

    public function handle(InstallationDoctor $doctor): int
    {
        $rows = $doctor->inspect();
        $this->table(['Check', 'Status', 'Action'], array_map(
            static fn (array $row): array => [$row['check'], strtoupper($row['status']), $row['hint']], $rows
        ));
        $this->line('Checks apply to this execution account; production remediation remains unsupported.');
        return in_array('fail', array_column($rows, 'status'), true) ? 1 : 0;
    }
}
