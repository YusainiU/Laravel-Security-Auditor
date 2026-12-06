# Compatibility

The v0.3.0 candidate declares PHP ^8.3, Illuminate console/support ^12.0 or ^13.0 and Symfony Process ^7.2 or ^8.0. Host framework and other dependency requirements also apply.

| Laravel | PHP | Evidence |
|---|---|---|
| 12.75.0 | 8.3.37 | Core integration passed |
| 12.75.0 | 8.4.28 | Core integration passed |
| 13.45.0 | 8.4.28 | Core integration passed |
| 12 or 13 | 8.5 | Formal testing deferred |
| 13 | 8.3 | Not verified; subject to framework constraints |

Composer 2.11.3 and Livewire 4.4.11 were used in operator-reported tests. Livewire is optional for CLI use. Tests used disposable local SQLite hosts; they do not establish production mutation safety or external browser penetration testing. PHP 8.3 supplementary sanitized child/worker executable checks remain uncollected. Latest worker changes passed targeted source regressions, not full matrix reruns. See INT17-RELEASE-READINESS.md and INT18-SECURITY-REVIEW.md.

Use composer check-platform-reqs on the actual host. CLI, FPM and worker PHP versions may differ. Never bypass platform requirements. PHP 8.5 installation may resolve successfully but is not certified.
