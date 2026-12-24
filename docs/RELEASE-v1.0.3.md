# Proposed Laravel Security Auditor v1.0.3 release notes

## Production remediation reliability

In v1.0.2 a production worker could correctly refuse group-writable dependencies and then fail to record the stop. The original history migration created a nullable `VARCHAR(255)`. The package-generated permission refusal measured 257 characters. On strict MySQL 8.0.46, the update failed with SQLSTATE `22001` and error `1406`. The v1.0.2 job caught the failure and appended a cache warning, allowing Laravel to print `DONE` while the primary history row stayed `running` with no finish time. The production command already returned failure based on persisted state and blocked future operations.

This candidate widens the diagnostic field to nullable text, preserves the original schema migrations and retained rows, and verifies terminal writes on the primary database. A failed write raises a sanitized job failure and keeps any recovery evidence. The production command and doctor reject an incompatible schema before execution. Diagnostics retain package-authored summaries and bounded text.

Composer remediation, rollback and their failed-job callbacks share the history transition guard. Legacy coordinator, recovery queue cleanup, final review and automatic restore acknowledgement also write status using their existing guarded or transactional paths. Their messages are fixed and below the old limit. The history acknowledgement table already stores free-form evidence in text fields. Other short columns hold structured values such as IDs and states. Review of a restored baseline and review of a verified permission stop retain different evidence and procedures.

## Install an exact candidate

Obtain the full candidate SHA from the reviewed development branch and verify it before use. In a backed-up disposable release-build checkout, configure the trusted Auditor Git repository as shown in the [installation guide](installation-and-upgrade.md#step-2--tell-composer-where-to-find-the-auditor). Preserve the application's existing Composer development dependency mode. Then pin the candidate:

```bash
auditor_sha=REPLACE_WITH_THE_REVIEWED_FULL_COMMIT_SHA
auditor_requirement="simplydigital/laravel-security-auditor:dev-fix/v1.0.3-remediation-history-persistence#$auditor_sha"
composer require "$auditor_requirement" --dry-run
composer require "$auditor_requirement"
php -r '
$lock = json_decode(file_get_contents("composer.lock"), true, 512, JSON_THROW_ON_ERROR);
foreach (array_merge($lock["packages"], $lock["packages-dev"]) as $package) {
    if ($package["name"] === "simplydigital/laravel-security-auditor") {
        exit(($package["source"]["reference"] ?? "") === $argv[1] ? 0 : 1);
    }
}
exit(1);
' "$auditor_sha"
```

Keep the other package entries unchanged with a targeted update. Verify the source reference and review the complete lock diff before deploying. Run the [upgrade and migration procedure](installation-and-upgrade.md#upgrade-to-the-v103-candidate) and [installation owner acceptance](production-remediation.md#v103-history-and-permission-checks). For Case Management operation `58a8b86b-1ac4-4cf0-8891-eff1c0f8f7a7`, complete the [staged held-operation review](backup-and-recovery.md#review-from-a-staged-candidate) before installing the candidate into the original dependency tree.

## Package verification

| Check | Result | Exit |
|---|---:|---:|
| Strict MySQL migration and history upgrade from v1.0.0, v1.0.1 and v1.0.2 | 34 checks | 0 |
| Strict MySQL Artisan queue and v1.0.2 replay on PHP 8.4 and 8.5 | 97 checks per run | 0 |
| SQLite Artisan queue on Laravel 12 and 13 | 85 checks per run | 0 |
| Audit and preview, approval fingerprint and replay | 79 checks | 0 |
| Remediation and rollback authorization | 608 combinations | 0 |
| Interrupted recovery, replacement, deletion and final review/queue cleanup | 320 checks | 0 |
| PHP syntax, strict Composer validation and PHP 8.4/8.5 platform checks | Passed | 0 |

The MySQL replay verifies real unsafe file modes, exact backup and linked package evidence, the tagged queue output, and controlled persistence failures. SQLite and MySQL 8.0.46 were exercised. Application deployment and served health remain separate installation acceptance.

## Release gate

The package candidate requires owner approval for merging, tagging and publication. Real application reconciliation, remediation activation and site acceptance remain operations for the installation owner.
