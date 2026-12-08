<?php

namespace Simplydigital\SecurityAuditor\Reporting;

// Pure schema validation only. Transport authentication and live infrastructure
// evidence are separate mandatory requirements.
final class HostQuiescenceProtocol
{
    public static function validOperationId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',$id) === 1;
    }

    public static function validRequest(string $action, mixed $id): bool
    {
        return $action === 'capability' ? $id === null
            : in_array($action,['acquire','inspect','release','verify_dependencies'],true) && self::validOperationId($id);
    }

    public static function response(string $action, mixed $id, mixed $payload): ?string
    {
        if (!self::validRequest($action,$id) || !is_array($payload) || count($payload)!==4
            || ($payload['version']??null)!==1 || ($payload['action']??null)!==$action
            || !array_key_exists('operation_id',$payload) || $payload['operation_id']!==$id) return null;
        $state = $payload['state']??null;
        $allowed = match($action) {
            'capability'=>['supported','unsupported'],
            'acquire'=>['held','uncertain'],
            'inspect'=>['held','released','uncertain'],
            'verify_dependencies'=>['verified','uncertain'],
            'release'=>['released','uncertain'],
        };
        return in_array($state,$allowed,true) ? $state : null;
    }
}
