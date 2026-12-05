<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class ComposerEnvironment
{
    public static function sanitized(): array
    {
        $environment = [];
        // Symfony Process treats false as removal from the inherited environment.
        // Use dedicated Composer home credentials, not inherited COMPOSER_AUTH.
        // Preserve network settings, but not Composer overrides.
        foreach (array_unique(array_merge(array_keys(getenv()), array_keys($_SERVER), array_keys($_ENV))) as $key) {
            if (is_string($key) && str_starts_with($key, 'COMPOSER_')
                && !in_array($key, ['COMPOSER_AUTH','COMPOSER_HOME','COMPOSER_CACHE_DIR'], true)) {
                $environment[$key] = false;
            }
        }
        $environment['COMPOSER_AUTH'] = false;
        $environment['COMPOSER'] = false;
        $environment['COMPOSER_NO_INTERACTION'] = '1';
        $environment['COMPOSER_PROCESS_TIMEOUT'] = '60';
        $environment['GIT_TERMINAL_PROMPT'] = '0';
        $environment['GIT_SSH_COMMAND'] = 'ssh -o BatchMode=yes -o ConnectTimeout=10 -o ServerAliveInterval=15 -o ServerAliveCountMax=2';
        $environment['SSH_ASKPASS_REQUIRE'] = 'never';
        $environment['GIT_ASKPASS'] = false;
        $environment['SSH_ASKPASS'] = false;
        return $environment;
    }
}
