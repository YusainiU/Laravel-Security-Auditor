# Changelog

## Unreleased — proposed v0.3.0

- Isolated Composer authentication checks, sanitized environment and bounded repository resolution diagnostics.
- Composer runtime diagnostics and unauthenticated GitHub quota checks.
- Backup compatibility preflight, private dependency snapshots and credential filename rejection.
- Preview expiry, binding and replay protections; resolution-plan verification.
- Recovery reconciliation, journal verification and abandoned queue cleanup safeguards.
- Worker authorization recheck immediately before dependency mutation; raw rollback exception reporting removed from the main catch.
- Expanded standalone, HTTP, Livewire, concurrency and recovery integration coverage.
- Verified operator-reported Laravel 12/PHP 8.3 and 8.4 and Laravel 13/PHP 8.4 combinations. PHP 8.5 testing deferred.
- Installation and security documentation improvements.

Production remediation and rollback remain unsupported. PHP CVE matching and npm apply are not implemented. The focused CLI and authorization regression passed all 12 assertions on PHP 8.4.28. Worker reauthorization was checked at policy and source-order level, not during a running worker preflight. Final source review and release acceptance remain pending.

## Earlier releases

Consult the repository's published tags and release notes for historical versions.
