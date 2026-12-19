# Security policy

## Reporting a vulnerability

Please report suspected vulnerabilities privately to the repository maintainer using GitHub private vulnerability reporting if enabled, or request a private reporting channel without disclosing exploit details. Do not post credentials, private logs, customer data or exploitable details in public issues.

Include the affected package version or commit, Laravel/PHP versions, minimal reproduction on a disposable host, expected and actual behavior, and redacted evidence. Do not test against systems without permission.

## Operational scope

Published 0.x versions support production auditing. Version 1.0 prepares opt-in Composer remediation under an administrator-approved maintenance window. The application's existing deployment workflow handles reviewed npm lockfiles and built assets. See [production remediation](docs/production-remediation.md) and the [security architecture](docs/security-architecture.md) for trust boundaries and recovery.

Consult published release tags and advisories for available fixes. No response-time or long-term support guarantee is made by this policy.
