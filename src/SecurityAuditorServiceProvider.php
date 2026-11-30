<?php

namespace Simplydigital\SecurityAuditor;

use Illuminate\Support\ServiceProvider;

final class SecurityAuditorServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([Commands\AuditCommand::class]);
        }
    }
}
