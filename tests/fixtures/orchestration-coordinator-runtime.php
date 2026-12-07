<?php
namespace {
    final class CoordinatorFixture {
        public static string $scenario = '';
        public static ?\Simplydigital\SecurityAuditor\Reporting\OrchestrationShutdown $shutdown = null;
        public static array $events = [];
        public static bool $down = false;
        public static int $authCalls = 0;
        public static int $recoveryCalls = 0;
        public static function step(string $name): void {
            self::$events[] = $name;
            if (self::$scenario === 'shutdown_'.$name) self::$shutdown?->request();
            if (self::$scenario === $name) throw new \RuntimeException('Injected '.$name);
        }
    }
    function app($class = null) {
        if ($class === \Simplydigital\SecurityAuditor\Reporting\HostQuiescence::class) return new \Simplydigital\SecurityAuditor\Reporting\CoordinatorHost();
        if ($class !== null) return new $class();
        return new class {
            public function runningInConsole() { return true; }
            public function environment($name) { return false; }
            public function isDownForMaintenance() { return CoordinatorFixture::$down; }
            public function maintenanceMode() { return $this; }
            public function deactivate() { CoordinatorFixture::step('deactivate'); CoordinatorFixture::$down = false; }
        };
    }
    function config($key,$default=null) { return $key === 'security-auditor.orchestration.service_uid' ? 1000 : ($key === 'app.maintenance.driver' ? 'file' : true); }
    function auth() { return new class {
        public function guard() { return $this; }
        public function getProvider() { return $this; }
        public function retrieveById($id) { return $id; }
    }; }
    function storage_path($path) { return '/unused-fixture/'.$path; }
    function base_path() { return '/unused-fixture'; }
}
namespace Simplydigital\SecurityAuditor\Reporting {
    function posix_geteuid() { return 1000; }
    final class OrchestrationQueueSettlement { public function settled(...$args) { return true; } }
    final class OrchestrationPreflight { public function inspect() { return 'preflight_passed'; } }
    final class DeploymentLock {
        public static function path() { return '/unused-fixture/lock'; }
        public function acquire($path) { return true; }
        public function held($path) { return true; }
        public function release() { \CoordinatorFixture::$events[] = 'lock_release'; }
    }
    final class CoordinatorHost implements ConfirmableHostQuiescence {
        private bool $active = false;
        private bool $done = false;
        public function supported(): bool { return \CoordinatorFixture::$scenario !== 'unsupported'; }
        public function acquire(string $operationId): void { \CoordinatorFixture::step('host'); $this->active = true; }
        public function held(string $operationId): bool { return $this->active; }
        public function released(string $operationId): bool { return $this->done; }
        public function release(string $operationId): void {
            \CoordinatorFixture::step('host_release');
            $this->done = true;
            $this->active = \CoordinatorFixture::$scenario === 'contradictory';
        }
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
            \CoordinatorFixture::$down = true;
            if (!$repo->recordMaintenance($id,$token,$revision,str_repeat('a',64))) throw new \RuntimeException('Fixture ownership failed');
            return true;
        }
    }
    final class MaintenanceIdentity { public static function matches($path,$digest) { return $digest === str_repeat('a',64); } public static function capture($path) { return str_repeat('a',64); } }
    final class OrchestrationExecutionGuard {
        public function __construct(...$args) {}
        public function assertReady(...$args) {}
    }
}
namespace Simplydigital\SecurityAuditor\Authorization {
    final class RemediationAuthorization {
        public function allows($user) {
            \CoordinatorFixture::$authCalls++;
            if (\CoordinatorFixture::$scenario === 'shutdown_approval') \CoordinatorFixture::$shutdown?->request();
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
            if (\CoordinatorFixture::$scenario === 'shutdown_execute') \CoordinatorFixture::$shutdown?->request();
            if (\CoordinatorFixture::$scenario === 'execution') throw new \RuntimeException('Injected execution failure');
            \Illuminate\Support\Facades\DB::table('security_auditor_remediations')->where('id',$this->id)->update(['status'=>'completed','verification'=>json_encode(['baseline'=>['status'=>'passed'],'after'=>['status'=>'passed']])]);
        }
    }
}
