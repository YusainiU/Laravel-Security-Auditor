<?php
namespace {
    final class CommandFixture {
        public static array $calls = [];
        public static string $result = '';
        public static function invoke(string $mode): string {
            self::$calls[] = $mode;
            if (self::$result === 'throw') throw new \RuntimeException('PRIVATE_FIXTURE_SECRET');
            return self::$result;
        }
    }
    function app($class) { return new $class(); }
}
namespace Simplydigital\SecurityAuditor\Reporting {
    final class OrchestrationPreflight {
        public function inspect(): string { return \CommandFixture::invoke('check'); }
    }
    final class OrchestrationRequestInspection {
        public function inspect(): string { return \CommandFixture::invoke('inspect-request'); }
    }
    final class OrchestrationCoordinator {
        public function runOne($shutdown): string { return \CommandFixture::invoke('run-once'); }
    }
}
