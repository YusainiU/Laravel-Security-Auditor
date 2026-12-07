<?php
namespace {
    final class ObservationFixture {
        public static string $scenario = '';
    }
    function app() {
        return new class {
            public function runningInConsole() { return ObservationFixture::$scenario !== 'web'; }
            public function environment($name) { return ObservationFixture::$scenario === 'production'; }
        };
    }
    function config($key) {
        if ($key === 'security-auditor.orchestration.service_uid') return ObservationFixture::$scenario === 'wrong_uid' ? 1001 : 1000;
        return !($key === 'security-auditor.orchestration.enabled' && ObservationFixture::$scenario === 'disabled')
            && !($key === 'security-auditor.remediation.enabled' && ObservationFixture::$scenario === 'remediation_disabled');
    }
}
namespace Simplydigital\SecurityAuditor\Reporting {
    function posix_geteuid() { return \ObservationFixture::$scenario === 'root' ? 0 : 1000; }
    final class DeploymentLock {
        public static function path() { return '/fixture/lock'; }
        public function held($path) { return \ObservationFixture::$scenario !== 'lock'; }
    }
}
