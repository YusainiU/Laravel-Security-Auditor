# Package release roadmap

## Version 1.0 completion

- [x] Verify installation, migrations and command registration in a fresh Laravel application and preserve history when upgrading the v0.3.0 schema.
- [x] Run package regressions and representative Laravel 12 and 13 tests for auditing, authorization, scheduled execution, shared locking and recovery.
- [x] Verify installation, configuration, usage and recovery docs. Record tested versions and limits in the [release notes](RELEASE-v1.0.0.md).
- [ ] Owner release decision. Merge, tagging and publication require separate approval.

## Installation prerequisites

Each production installation controls its own rollout and acceptance under the [production runbook](production-remediation.md#installation-acceptance). Package completion is determined by local verification. Application-specific acceptance, infrastructure work and production activation require a separate mandate.

## Out of scope

PHP runtime CVE matching, live npm mutation and experimental host orchestration expansion are separate projects. Use reviewed npm lockfile proposals and the application's asset release process.
