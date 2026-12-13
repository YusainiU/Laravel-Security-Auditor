<?php

namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;
use Simplydigital\SecurityAuditor\Reporting\{DeploymentLock, DependencyProposal, WorkerPermissions};
use Simplydigital\SecurityAuditor\Scanners\DependencyScanner;

final class ProposeUpdatesCommand extends Command
{
    protected $signature = 'security:propose-updates {--isolated : Confirm this is a disposable CI checkout}';
    protected $description = 'Resolve audited Composer and npm lockfiles privately for administrator review';

    public function handle(DependencyScanner $scanner): int
    {
        $lock = new DeploymentLock();
        $stage = 'isolated checkout prerequisites';
        try {
            $uid = posix_geteuid();
            $root = storage_path('app/security-auditor/proposals');
            if (!$this->option('isolated') || !app()->runningInConsole() || app()->environment('production')
                || !$uid || !WorkerPermissions::privateDirectory($root, $uid)
                || !$lock->acquire(DeploymentLock::path())) {
                throw new \RuntimeException();
            }

            $stage = 'private resolution';
            $directory = $root.'/.partial-'.bin2hex(random_bytes(16));
            if (!mkdir($directory, 0700)) throw new \RuntimeException();
            $proposal = (new DependencyProposal($scanner))->resolve($directory);

            $stage = 'publishing proposal';
            $id = hash('sha256', json_encode($proposal, JSON_THROW_ON_ERROR));
            $destination = $root.'/'.$id;
            if (!$lock->held(DeploymentLock::path()) || file_exists($destination) || is_link($destination)
                || !rename($directory, $destination)) {
                throw new \RuntimeException();
            }
            $this->line(json_encode(['id'=>$id] + $proposal, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error("Proposal refused during $stage. Check locks, inputs, audits and private solver configuration.");
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
