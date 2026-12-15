# Security policy

## Reporting a vulnerability

Please report suspected vulnerabilities privately to the repository maintainer using GitHub private vulnerability reporting if enabled, or request a private reporting channel without disclosing exploit details. Do not post credentials, private logs, customer data or exploitable details in public issues.

Include the affected package version or commit, Laravel/PHP versions, minimal reproduction on a disposable host, expected and actual behavior, and redacted evidence. Do not test against systems without permission.

## Operational scope

Production dependency auditing is supported; production remediation and rollback are unsupported. PHP runtime inspection is not CVE matching. Direct npm apply is unavailable. The signed host updater has exercised Composer and npm in disposable testing only. See docs/security-architecture.md for trust boundaries.

Consult published release tags and advisories for available fixes. No response-time or long-term support guarantee is made by this policy.
