<?php

namespace Simplydigital\SecurityAuditor;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Contracts\Auth\Authenticatable;

final class SecurityAuditorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/security-auditor.php', 'security-auditor');
        $this->app->singleton(Reporting\ProductionRemediation::class);
        if (config('security-auditor.orchestration.enabled') === true
            && $this->app->runningInConsole()
            && !$this->app->environment('production')
            && PHP_OS_FAMILY === 'Linux'
            && !$this->app->bound(Reporting\HostQuiescence::class)) {
            $this->app->singleton(Reporting\HostQuiescence::class, static fn () =>
                new Reporting\LocalHostQuiescence(new Reporting\NativeHostQuiescenceTransport()));
        }
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->registerConfiguredGates();
        if ($this->app->runningInConsole()) {
            $this->commands([Commands\AuditCommand::class, Commands\FixCommand::class, Commands\ProposeUpdatesCommand::class, Commands\DoctorCommand::class, Commands\ComposerDoctorCommand::class, Commands\ComposerRepositoryCommand::class, Commands\GithubQuotaCommand::class, Commands\WorkerCheckCommand::class, Commands\DeploymentLockCommand::class, Commands\BackupVerifyCommand::class, Commands\BackupCreateCommand::class, Commands\BackupCheckCommand::class, Commands\BackupDeleteCommand::class, Commands\BackupCleanupCommand::class, Commands\BackupRestoreCommand::class, Commands\RecoveryReconcileCommand::class, Commands\HistoryAcknowledgeCommand::class, Commands\OrchestrationReconcileCommand::class, Commands\OrchestrationRetireCommand::class, Commands\OrchestrationLifecycleCheckCommand::class, Commands\RemediateCommand::class, Commands\ProductionRemediationCommand::class]);
            $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
                $schedule->command('security:backup-cleanup --apply')->dailyAt('03:00')->withoutOverlapping(1440)->skip(fn()=>app()->environment('production'));
            });
            $this->commands([Commands\DatabaseHealthCommand::class]);
            $this->publishes([
                __DIR__.'/../config/security-auditor.php' => config_path('security-auditor.php'),
            ], 'security-auditor-config');
        }
        if (!config('security-auditor.web_enabled') || !class_exists(\Livewire\Livewire::class)) {
            return;
        }
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'security-auditor');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'security-auditor');
        \Livewire\Livewire::component('security-auditor.dashboard', Livewire\SecurityDashboard::class);
        Route::middleware(['web', 'auth', 'can:run-security-audit'])
            ->get('/security-auditor', static fn () => view('security-auditor::dashboard'))
            ->name('security-auditor.dashboard');
        \Livewire\Livewire::component('security-auditor.history', Livewire\RemediationHistory::class);
        Route::middleware(['web', 'auth', 'can:run-security-audit', 'can:run-security-remediation'])
            ->get('/security-auditor/history', static fn () => view('security-auditor::history'))
            ->name('security-auditor.history');
        \Livewire\Livewire::component('security-auditor.backups', Livewire\BackupManagement::class);
        Route::middleware(['web','auth','can:run-security-audit','can:run-security-remediation'])
            ->get('/security-auditor/backups', static fn () => view('security-auditor::backups'))
            ->name('security-auditor.backups');
    }

    private function registerConfiguredGates(): void
    {
        foreach ([
            'run-security-audit',
            'run-security-remediation',
            'run-production-security-remediation',
            'run-security-rollback',
            'run-production-security-rollback',
        ] as $ability) {
            $key = 'security-auditor.authorization.'.$ability;
            if (is_array(config($key)) && config($key) !== [] && !Gate::has($ability)) {
                Gate::define($ability, static function (Authenticatable $user) use ($key): bool {
                    $id = $user->getAuthIdentifier();
                    $allowed = config($key);

                    return auth()->getDefaultDriver() === 'web'
                        && config('auth.guards.web.driver') === 'session'
                        && (is_int($id) || (is_string($id) && $id !== ''))
                        && is_array($allowed) && in_array((string) $id, $allowed, true);
                });
            }
        }
    }
}
