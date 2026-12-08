<?php
namespace {
    final class ReleaseFixture {
        public static string $scenario = '';
        public static bool $down = true;
        public static int $calls = 0;
        public static int $hostCalls = 0;
    }
    function app($class = null) {
        if ($class !== null) return new $class();
        return new class {
            public function runningInConsole() { return true; }
            public function environment($name) { return false; }
            public function isDownForMaintenance() { return ReleaseFixture::$down; }
            public function maintenanceMode() { return $this; }
            public function deactivate() {
                ReleaseFixture::$calls++;
                if (ReleaseFixture::$scenario === 'deactivate_error') throw new \RuntimeException('Injected');
                if (ReleaseFixture::$scenario !== 'still_down') ReleaseFixture::$down = false;
                if (ReleaseFixture::$scenario === 'partial') throw new \RuntimeException('Injected after deactivation');
            }
        };
    }
    function config($key,$default=null) {
        if ($key === 'security-auditor.orchestration.service_uid') return 1000;
        return $key === 'app.maintenance.driver' ? 'file' : !($key === 'security-auditor.verification.enabled' && ReleaseFixture::$scenario === 'disabled');
    }
    function auth() { return new class {
        public function guard() { return $this; }
        public function getProvider() { return $this; }
        public function retrieveById($id) { return $id; }
    }; }
    function storage_path($path) { return sys_get_temp_dir().'/auditor-release-'.getmypid().'/'.$path; }
    function base_path() { return '/unused-fixture'; }
}
namespace Simplydigital\SecurityAuditor\Reporting {
    function posix_geteuid() { return 1000; }
    final class DeploymentLock {
        public static function path() { return '/unused'; }
        public function held($path) { return \ReleaseFixture::$scenario !== 'lock'; }
    }
    final class MaintenanceIdentity {
        public static function matches($path,$digest) { return \ReleaseFixture::$scenario !== 'identity'; }
    }
    final class LiveRecoveryState {
        public function __construct(...$args) {}
        public function assertClear() { if (\ReleaseFixture::$scenario === 'recovery') throw new \RuntimeException('Injected'); }
    }
    final class DependencySnapshot {
        public function liveDigest(string $path): string { return str_repeat(\ReleaseFixture::$scenario === 'vendor_changed' ? 'c' : 'b', 64); }
    }
    final class OrchestrationQueueSettlement {
        public function settled(...$args) { return \ReleaseFixture::$scenario !== 'queue'; }
    }
}
namespace Simplydigital\SecurityAuditor\Authorization {
    final class RemediationAuthorization {
        public function allows($user) { return \ReleaseFixture::$scenario !== 'denied'; }
    }
}

namespace Simplydigital\SecurityAuditor\Jobs {
    final class RemediateComposer {
        public static function fingerprint(): string { return str_repeat(\ReleaseFixture::$scenario === 'manifest_changed' ? 'd' : 'a', 64); }
    }
}
