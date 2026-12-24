# Laravel Security Auditor v1.0.3 release notes

## Production remediation reliability

In v1.0.2 a production worker could correctly refuse group-writable dependencies and then fail to record the stop. The original history migration created a nullable `VARCHAR(255)`. The package-generated permission refusal measured 257 characters. On strict MySQL 8.0.46, the update failed with SQLSTATE `22001` and error `1406`. The v1.0.2 job caught the failure and appended a cache warning, allowing Laravel to print `DONE` while the primary history row stayed `running` with no finish time. The production command already returned failure based on persisted state and blocked future operations.

v1.0.3 widens the diagnostic field to nullable text, preserves the original schema migrations and retained rows, and verifies terminal writes on the primary database. A failed write raises a sanitized job failure and keeps any recovery evidence. The production command and doctor reject an incompatible schema before execution. Diagnostics retain package-authored summaries and bounded text.

Composer remediation, rollback and their failed-job callbacks share the history transition guard. Legacy coordinator, recovery queue cleanup, final review and automatic restore acknowledgement also write status using their existing guarded or transactional paths. Their messages are fixed and below the old limit. The history acknowledgement table already stores free-form evidence in text fields. Other short columns hold structured values such as IDs and states. Review of a restored baseline and review of a verified permission stop retain different evidence and procedures.

## Install or upgrade

From a backed-up release-build checkout, configure the trusted Git repository if needed. Keep the normal `security-auditor` repository entry and remove any separate candidate-only override before resolving the stable release. Preserve the existing Composer development dependency mode.

```bash
composer require 'simplydigital/laravel-security-auditor:1.0.3' --dry-run
composer require 'simplydigital/laravel-security-auditor:1.0.3'
php artisan migrate:status
```

Review the lockfile changes and back up the application and database. Apply the reviewed pending migrations, including `2026_12_24_000001_widen_security_auditor_remediation_message`, before enabling remediation. Use the [stable upgrade procedure](installation-and-upgrade.md#upgrade-an-existing-installation), the [runtime permission check](installation-and-upgrade.md#script--inspect-and-correct-runtime-dependency-permissions), and the [owner acceptance checklist](production-remediation.md#v103-history-and-permission-checks).

## Owner-reported production acceptance

On 24 December 2026, the Case Management application owner reported that approved Composer operation `e159a3c6-e0da-4659-9b3b-1d33d205465b` completed in 56 seconds. Six packages were upgraded and Composer advisories fell from six to zero. Baseline and post-remediation health, database health, Composer platform requirements, dependency snapshot preflight, runtime permissions and ownership, history persistence, and a fresh Composer audit passed. The owner reported no pending recovery marker.

## Package verification

| Check | Result | Exit |
|---|---:|---:|
| Standalone PHP regression suites | 70 scripts | 0 |
| Documented runtime permission helper | 24 checks | 0 |
| Strict MySQL migration and history upgrade from v1.0.0, v1.0.1 and v1.0.2 | 34 checks | 0 |
| Strict MySQL Artisan queue and v1.0.2 replay on PHP 8.4 and 8.5 | 97 checks per run | 0 |
| SQLite Artisan queue on Laravel 12 and 13 | 85 checks per run | 0 |
| Audit and preview, approval fingerprint and replay | 79 checks | 0 |
| Remediation and rollback authorization | 608 combinations | 0 |
| Interrupted recovery, replacement, deletion and final review/queue cleanup | 320 checks | 0 |
| PHP syntax, strict Composer validation and PHP 8.4/8.5 platform checks | Passed | 0 |

The MySQL replay verifies real unsafe file modes, exact backup and linked package evidence, the tagged queue output, and controlled persistence failures. SQLite and MySQL 8.0.46 were exercised. Application deployment and served health remain separate installation acceptance.

## Installation acceptance

Application deployment, reconciliation and served health verification follow the installation owner's procedures.
