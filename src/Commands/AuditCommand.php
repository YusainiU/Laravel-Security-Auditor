<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;

final class AuditCommand extends Command
{
    protected $signature = 'security:audit {--php} {--composer} {--npm}';
    protected $description = 'Audit locked dependencies and inspect the PHP runtime';

    public function handle(DependencyScanner $scanner): int
    {
        $all = !($this->option('php') || $this->option('composer') || $this->option('npm'));
        $status = 0;
        if ($all || $this->option('php')) {
            $this->line('PHP CLI: '.PHP_VERSION);
            $this->warn('Runtime CVE status not verified. Check OS vendor advisories and https://www.php.net/supported-versions.php');
            $status = 2;
        }
        foreach (['composer', 'npm'] as $name) {
            if (!$all && !$this->option($name)) {
                continue;
            }
            if ($name === 'npm' && !is_file(base_path('package.json'))) {
                $this->line('NPM: not applicable');
                continue;
            }
            $result = $scanner->scan($name, base_path());
            $this->line(strtoupper($name).': '.$result['status']);
            foreach ($result['findings'] as $finding) {
                $this->line(json_encode($finding, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
            }
            $status = max($status, $result['code']);
        }
        return $status;
    }
}
