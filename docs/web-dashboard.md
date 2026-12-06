# Web dashboard and dedicated worker

Install compatible Livewire 4 in the host if absent. Enable SECURITY_AUDITOR_WEB_ENABLED=true in the host configuration; keep remediation, rollback and production opt-in false for auditing. Define run-security-audit using the host's actual administrator policy. History and backups additionally require run-security-remediation; rollback requires run-security-rollback. Never grant permissions to every authenticated user. Clear relevant config/route caches and inspect php artisan route:list --name=security-auditor.

Routes relative to the application base URL: /security-auditor, /security-auditor/history, /security-auditor/backups. Test guest and unauthorized denial as well as authorized access. Web scans are synchronous. Use separate private audit directories for web and CLI identities; do not give web accounts write access to source/vendor.

## Non-production background workflow
Only on a disposable backed-up host, provision database or Redis queue and shared atomic cache, reviewed migrations, private worker-owned directories and a stable deployment lock. Configure retry_after >1900 (2100 recommended), persistent failed-job storage and the dedicated connection. Enable remediation only after reviewing security architecture. Coordinate the maintenance window before submitting any mutation. Prepare and review the preview while the authorized dashboard is accessible. Keep the dedicated mutation worker stopped until the host is in file maintenance mode and competing processes are quiesced. Submit the approved operation before entering maintenance if normal maintenance middleware blocks dashboard access; do not weaken authorization or expose a maintenance bypass. Ensure no other worker consumes the dedicated queue. Start the non-root worker with the configured connection (database example):

```bash
php artisan queue:work database --queue=security-remediation --timeout=1800 --tries=1 --sleep=1 --force
```

--force allows the dedicated worker to run during maintenance; never use it to bypass production restrictions. Run security:worker-check then security:doctor in a separate terminal. Readiness expires after 300 seconds. Workers reauthorize before mutation and refuse execution without required maintenance and preflight checks. Keep the application offline during recovery and review results independently. Rollback may reintroduce vulnerabilities. Do not retry interrupted jobs blindly. See [backup and recovery](backup-and-recovery.md), [environment](environment.md) and [security architecture](security-architecture.md). No production remediation or rollback.
