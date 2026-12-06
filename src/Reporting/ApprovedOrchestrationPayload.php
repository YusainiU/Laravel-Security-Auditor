<?php

namespace Simplydigital\SecurityAuditor\Reporting;

final class ApprovedOrchestrationPayload
{
    public function __construct(
        public readonly string $fingerprint,
        public readonly string $scope,
        public readonly string $plan,
        public readonly int $expiresAt
    ) {
        foreach ([$fingerprint, $scope, $plan] as $digest) {
            if (!preg_match('/^[a-f0-9]{64}$/D', $digest)) {
                throw new \InvalidArgumentException('Invalid approved digest.');
            }
        }
        if ($expiresAt <= 0) throw new \InvalidArgumentException('Invalid approval expiry.');
    }

    public function assertFresh(int $now): void
    {
        if ($this->expiresAt <= $now || $this->expiresAt > $now + 300) {
            throw new \RuntimeException('Approval expired or invalid.');
        }
    }

    public function encode(): string
    {
        return json_encode([$this->fingerprint, $this->scope, $this->plan, $this->expiresAt], JSON_THROW_ON_ERROR);
    }

    public static function decode(string $value): self
    {
        if (strlen($value) > 256) throw new \InvalidArgumentException('Invalid approval payload.');
        $data = json_decode($value, true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !array_is_list($data) || count($data) !== 4
            || !is_string($data[0]) || !is_string($data[1]) || !is_string($data[2]) || !is_int($data[3])) {
            throw new \InvalidArgumentException('Invalid approval payload.');
        }
        return new self(...$data);
    }
}
