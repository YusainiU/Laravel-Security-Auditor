# Web dashboard and dedicated worker

Install compatible Livewire 4 in the host if absent. Enable SECURITY_AUDITOR_WEB_ENABLED=true in the host configuration; keep remediation, rollback and production opt-in false for auditing. Define run-security-audit using the host's actual administrator policy. History and backups additionally require run-security-remediation; rollback requires run-security-rollback. Never grant permissions to every authenticated user. Clear relevant config/route caches and inspect php artisan route:list --name=security-auditor.

Routes relative to the application base URL: /security-auditor, /security-auditor/history, /security-auditor/backups. Test guest and unauthorized denial as well as authorized access. Web scans are synchronous. Use separate private audit directories for web and CLI identities; do not give web accounts write access to source/vendor.

## Configure administrator access

For Laravel's default `web` session guard, publish `config/security-auditor.php` and enter the existing trusted administrator user IDs as strings. Each permission starts with an empty list. For example, this grants member ID `42` auditing only.

```php
'authorization' => [
    'run-security-audit' => ['42'],
],
```

Add explicit entries for each separate ability the administrator needs. Production Composer approval requires the audit, remediation and production remediation abilities. Keep rollback abilities empty unless using an approved rollback workflow. Remove IDs before disabling or reassigning accounts and refresh cached config and long-lived workers before executing any queued operation. Use the application's Laravel gates if authorization depends on roles, disabled accounts, tenants, a different guard or other policy. Defined application gates take precedence over configuration. Verify guest and regular-user denial and administrator access after applying the configuration.

## Production background workflow

Use the [production runbook](production-remediation.md) to configure the production gates and dedicated maintenance worker. Review the Composer preview and queue the approved change before entering maintenance.

## Non-production background workflow
Only on a disposable backed-up host, provision database or Redis queue and shared atomic cache, reviewed migrations, private worker-owned directories and a stable deployment lock. Configure retry_after >1900 (2100 recommended), persistent failed-job storage and the dedicated connection. Enable remediation only after reviewing security architecture. Coordinate the maintenance window before submitting any mutation. Prepare and review the preview while the authorized dashboard is accessible. Keep the dedicated mutation worker stopped until the host is in file maintenance mode and competing processes are quiesced. Submit the approved operation before entering maintenance if normal maintenance middleware blocks dashboard access; do not weaken authorization or expose a maintenance bypass. Ensure no other worker consumes the dedicated queue. Start the non-root worker with the configured connection (database example):

```bash
php artisan queue:work database --queue=security-remediation --timeout=1800 --tries=1 --sleep=1 --force
```

--force allows the dedicated worker to run during maintenance; never use it to bypass production restrictions. Run security:worker-check then security:doctor in a separate terminal. Readiness expires after 300 seconds. Workers reauthorize before mutation and refuse execution without required maintenance and preflight checks. Keep the application offline during recovery and review results independently. Rollback may reintroduce vulnerabilities. Do not retry interrupted jobs blindly. See [backup and recovery](backup-and-recovery.md), [environment](environment.md) and [security architecture](security-architecture.md).

## Experimental host orchestration

Leave host orchestration disabled for ordinary installations. The experimental dashboard path needs recent coordinator evidence before accepting an approved request. An accepted request does not establish completion. If an operation is unresolved, preserve the admission hold, avoid switching modes, and follow [experimental recovery guidance](backup-and-recovery.md#experimental-recovery).
