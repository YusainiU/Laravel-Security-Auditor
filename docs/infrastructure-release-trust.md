# Release trust boundary

The dedicated authenticated remediation UID is trusted to request normal release only after application verification, recovery clearance, maintenance ownership checks and durable application release intent. This UID already has dependency mutation privileges. The root controller must not execute application PHP as root or accept arbitrary service names, paths or commands from that UID.

This trust boundary is approved for the dedicated non-production host profile. It replaces the independent root approval requirement for normal release, but is not yet a deployed authorization mechanism. A compromised remediation UID can misrepresent application completion; independent root verification of Laravel state is not provided. Deployments requiring that stronger boundary must remain unsupported.

The root controller must independently verify its matching held journal, admission barrier, exclusive lease and dedicated topology. An interrupted or uncertain operation must not be automatically reopened, including after daemon restart. Restoration must record durable intent and preserve previous service states. Partial restoration requires operator review.

The existing admission provider and daemon remain disabled until a restoration protocol and disposable systemd host acceptance establish these guarantees. Shared service pools are unsupported. No production mutation is permitted.
