<?php
namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Contracts\Cache\Repository;

final class PreviewApproval
{
    public function __construct(private Repository $cache) {}

    private function digest(array $binding): string
    {
        return hash('sha256', json_encode($binding, JSON_THROW_ON_ERROR));
    }

    public function issue(array $binding): string
    {
        $nonce = bin2hex(random_bytes(32));
        if (!$this->cache->put('security-auditor:preview:'.$nonce, $this->digest($binding), 300)) {
            throw new \RuntimeException('Preview persistence failed');
        }
        return $nonce;
    }

    public function consume(?string $nonce, array $binding, string $user, string $fingerprint): void
    {
        if (!is_string($nonce) || !preg_match('/^[a-f0-9]{64}$/D',$nonce)
            || count($binding)!==5 || $binding[0]!==$user || $binding[1]!==$fingerprint
            || !is_int($binding[4]) || $binding[4]<=time()) {
            throw new \RuntimeException('Run a fresh preview');
        }
        $key = 'security-auditor:preview:'.$nonce;
        $lock = $this->cache->getStore()->lock($key.':consume',60);
        if (!$lock->get()) throw new \RuntimeException('Preview submission already in progress');
        try {
            $stored = $this->cache->get($key);
            if (!is_string($stored) || !hash_equals($stored,$this->digest($binding)) || $binding[4]<=time()) {
                throw new \RuntimeException('Preview expired, changed or already used');
            }
            if (!$lock->isOwnedByCurrentProcess() || !$this->cache->forget($key)) {
                throw new \RuntimeException('Cannot consume preview');
            }
        } finally {
            $lock->release();
        }
    }
}
