<?php
namespace Simplydigital\SecurityAuditor\Reporting {
    // Model the configured non-root service account regardless of the test runner.
    function posix_geteuid(): int { return 1001; }
}
namespace {
    use Simplydigital\SecurityAuditor\Reporting\ApplicationVerification;
    use Simplydigital\SecurityAuditor\Reporting\OrchestrationPreflight;
    foreach (['ApplicationVerification', 'DeploymentLock', 'OrchestrationPreflight', 'OrchestrationServiceIdentity'] as $name) {
        require __DIR__.'/../src/Reporting/'.$name.'.php';
    }

    function config(string $name, mixed $default = null): mixed {
        return $GLOBALS['settings'][$name] ?? $default;
    }
    function app(?string $class = null): object {
        if ($class === ApplicationVerification::class) return new ApplicationVerification();
        return new class {
            public function runningInConsole(): bool { return true; }
            public function environment(string|array $names): bool { return in_array('local', (array)$names, true); }
            public function bound(string $class): bool { return false; }
        };
    }

    $GLOBALS['settings'] = [
        'security-auditor.orchestration.enabled' => true,
        'security-auditor.remediation.enabled' => true,
        'security-auditor.orchestration.service_uid' => 1001,
        'security-auditor.verification.isolated_host' => true,
        'security-auditor.verification.timeout' => 600,
    ];
    $preflight = new OrchestrationPreflight();
    foreach ([true, false] as $enabled) {
        $GLOBALS['settings']['security-auditor.verification.enabled'] = $enabled;
        $expected = $enabled ? 'verification_preflight_failed' : 'quiescence_unsupported';
        if ($preflight->inspect() !== $expected) throw new RuntimeException("Expected $expected");
    }
    echo "PASS: invalid enabled verification refused before host inspection; disabled verification proceeds to host inspection.\n";
}
