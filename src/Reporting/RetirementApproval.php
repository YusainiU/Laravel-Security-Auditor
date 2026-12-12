<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class RetirementApproval
{
    public static function verify(string $approval, string $signature, string $operation, string $digest, string $key): void
    {
        if (strlen($approval) > 8192 || !preg_match('/^[a-f0-9]{128}$/D', $signature)
            || !sodium_crypto_sign_verify_detached(hex2bin($signature), $approval, hex2bin($key))) {
            throw new \RuntimeException('Invalid retirement signature.');
        }
        $data = json_decode($approval, true, 8, JSON_THROW_ON_ERROR);
        $now = time();
        if (!is_array($data) || array_keys($data) !== ['purpose','operation','proposal','issued','archive','units']
            || $data['purpose'] !== 'retire-legacy-without-release-v1' || $data['operation'] !== $operation
            || $data['proposal'] !== $digest
            || !is_int($data['issued']) || $data['issued'] > $now || $data['issued'] <= $now - 900
            || !is_array($data['archive']) || array_keys($data['archive']) !== ['journal','state','blocked','restoring']
            || $data['archive']['blocked'] !== $data['archive']['restoring']
            || !is_array($data['units']) || !array_is_list($data['units']) || !$data['units']
            || json_encode($data, JSON_THROW_ON_ERROR) !== $approval) {
            throw new \RuntimeException('Invalid retirement approval.');
        }
        foreach ($data['archive'] as $hash) {
            if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) throw new \RuntimeException();
        }
        foreach ($data['units'] as $unit) {
            if (!is_string($unit) || !preg_match('/^[A-Za-z0-9_@.-]+\.service$/D', $unit)) throw new \RuntimeException();
        }
        if (count(array_unique($data['units'])) !== count($data['units'])) throw new \RuntimeException();
    }
}
