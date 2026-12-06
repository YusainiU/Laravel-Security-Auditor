<?php
namespace {
    final class CoordinatorFixture {
        public static string $scenario = '';
        public static array $events = [];
        public static int $authCalls = 0;
        public static int $recoveryCalls = 0;
        public static function step(string $name): void {
            self::$events[] = $name;
            if (self::$scenario === $name) throw new \RuntimeException('Injected '.$name);
        }
    }
    function app($class) { return new $class(); }
    function auth() { return new class {
        public function guard() { return $this; }
        public function getProvider() { return $this; }
        public function retrieveById($id) { return $id; }
    }; }
    function storage_path($path) { return '/unused-fixture/'.$path; }
    function base_path() { return '/unused-fixture'; }
}
namespace Simplydigital\SecurityAuditor\Reporting {
    final class OrchestrationPreflight { public function inspect() { return 'preflight_passed'; } }
    final class DeploymentLock {
        public static function path() { return '/unused-fixture/lock'; }
        public function acquire($path) { return true; }
        public function release() { \CoordinatorFixture::$events[] = 'lock_release'; }
    }
    final class HostQuiescence {
        public function acquire($id) { \CoordinatorFixture::step('host'); }
        public function release($id) { \CoordinatorFixture::$events[] = 'host_release'; }
    }
    final class LiveRecoveryState {
        public function __construct(...$args) {}
        public function assertClear() {
            \CoordinatorFixture::$recoveryCalls++;
            \CoordinatorFixture::step('recovery');
            if (\CoordinatorFixture::$scenario === 'verification' && \CoordinatorFixture::$recoveryCalls === 2) throw new \RuntimeException('Recovery marker retained');
        }
    }
    final class OrchestrationMaintenance {
        public function prepare($lock,$host,$repo,$id,$token,$revision) {
            \CoordinatorFixture::step('maintenance');
            if (!$repo->recordMaintenance($id,$token,$revision,str_repeat('a',64))) throw new \RuntimeException('Fixture ownership failed');
            return true;
        }
    }
    final class MaintenanceIdentity { public static function capture($path) { return str_repeat('a',64); } }
    final class OrchestrationExecutionGuard {
        public function __construct(...$args) {}
        public function assertReady(...$args) {}
    }
}
namespace Simplydigital\SecurityAuditor\Authorization {
    final class RemediationAuthorization {
        public function allows($user) {
            \CoordinatorFixture::$authCalls++;
            return \CoordinatorFixture::$scenario !== 'denied' && !(\CoordinatorFixture::$scenario === 'revoked' && \CoordinatorFixture::$authCalls > 1);
        }
    }
}
namespace Simplydigital\SecurityAuditor\Scanners { final class DependencyScanner {} }
namespace Simplydigital\SecurityAuditor\Jobs {
    final class RemediateComposer {
        public function __construct(private string $id, ...$args) {}
        public static function fingerprint() { return str_repeat(\CoordinatorFixture::$scenario === 'changed' ? 'b' : 'a',64); }
        public function executeOrchestrated($scanner,$guard) {
            \CoordinatorFixture::$events[] = 'execute';
            if (\CoordinatorFixture::$scenario === 'execution') throw new \RuntimeException('Injected execution failure');
            \Illuminate\Support\Facades\DB::table('security_auditor_remediations')->where('id',$this->id)->update(['status'=>'completed']);
        }
    }
}
