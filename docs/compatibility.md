# Compatibility

| Component | Requirements |
|---|---|
| PHP and Laravel | PHP ^8.3, Illuminate Console and Support 12 or 13. The selected Laravel release may require a newer PHP version. |
| Symfony Process | ^7.2 or ^8.0, as resolved by Composer for the host PHP version |
| Composer audits | A maintained Composer release with `audit --locked` and access to configured advisory services |
| npm audits | Trusted Node.js and npm executables, a root `package.json` and `package-lock.json`, and access to the configured registry |
| Optional dashboard | Livewire 4, a configured authentication guard and explicit Auditor permissions |
| Production Composer worker | CLI PHP with POSIX and PCNTL, dedicated database or Redis queue, a shared persistent cache and a canonical local application and storage layout |

Run `composer check-platform-reqs` with the actual host runtimes. CLI, web and worker PHP can differ. Keep Composer platform checks enabled.

The published release was verified with Laravel 12.77.0 on PHP 8.3.37 and Laravel 13.48.0 on PHP 8.4.28. See the [v1.0.0 release notes](RELEASE-v1.0.0.md#validation) for the verification scope. Audit-only use does not require a queue worker, systemd controller or native transport. Enable production mutation only after completing the [installation acceptance checks](production-remediation.md#installation-acceptance).
