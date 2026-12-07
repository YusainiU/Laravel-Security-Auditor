<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class OrchestrationShutdown
{
    private bool $requested = false;

    public function request(): void { $this->requested = true; }
    public function requested(): bool { return $this->requested; }

    public function assertRunning(): void
    {
        if ($this->requested) throw new \RuntimeException('Shutdown requested; independent review required.');
    }

    // Only the standalone command installs handlers. Never interrupt a transaction
    // or subprocess from a signal handler. Restore previous handlers on exit.
    public function run(callable $operation): string
    {
        if (!function_exists('pcntl_signal') || !function_exists('pcntl_signal_get_handler')
            || !function_exists('pcntl_async_signals')) return 'signal_support_unavailable';
        $previous = [];
        $async = pcntl_async_signals();
        try {
            foreach ([SIGTERM,SIGINT] as $signal) {
                $handler = pcntl_signal_get_handler($signal);
                if ($handler === false) return 'signal_support_unavailable';
                $previous[$signal] = $handler;
                if (!pcntl_signal($signal,fn()=> $this->request())) return 'signal_support_unavailable';
            }
            pcntl_async_signals(true);
            return $this->requested() ? 'shutdown_requested' : $operation($this);
        } finally {
            foreach ($previous as $signal=>$handler) pcntl_signal($signal,$handler);
            pcntl_async_signals($async);
        }
    }
}
