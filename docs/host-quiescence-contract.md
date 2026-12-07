# Host quiescence contract (OR-04.11A)

Status: proposed infrastructure contract; not a working host adapter. Production mutation remains prohibited.

## Supported topology

Initial target: single Linux host, systemd, dedicated application HTTP/PHP services, queue consumers and scheduler. Every process that can execute application code or modify dependencies must participate. Shared PHP pools, unmanaged cron, external workers, multiple hosts and uncoordinated deployment tools are unsupported until independently integrated. WSL is suitable for component tests, not evidence of this topology.

## Trust boundary

A separately installed infrastructure controller owns the exclusion mechanism and durable operation records. Its configuration, executable and state must not be writable by the web or remediation identity. The dedicated non-root remediation account may request only fixed operations for its own application over a restricted local IPC channel. Authenticate the peer using OS credentials, not request-provided UID. No arbitrary commands, paths, service names, environment variables or sudo from PHP. Infrastructure setup requires an operator; normal approved remediation should not.

## Protocol

Version 1, fixed application binding established by infrastructure configuration. Actions: capability, acquire, inspect, release. Operation IDs are canonical lowercase UUIDs. Capability has no operation ID; all other actions require one. Responses use a bounded, strict schema with matching version, action and operation ID. Unknown, malformed, contradictory, stale or unavailable evidence fails closed. Transport must authenticate the controller and bind replies to the request; schema validation alone is not authentication.

Capability is read-only and establishes that the configured topology is supported, not that it is currently drained. Acquire must durably record intent before closing admission, then drain existing work and positively verify exclusion. Inspect must independently verify current exclusion or positive operation-specific release evidence. Release must require the same operation ownership and verified completion from the trusted coordinator, never simply absence of a lock. A different operation cannot overwrite unresolved evidence.

## Lifecycle

- Record acquiring intent durably before any infrastructure change.
- Close admission outside the application (including direct backend access), stop new scheduler/queue work, drain existing work with bounded deadlines. Coordinate deployment tools under the same exclusion contract.
- Verify all configured services and competing processes are excluded before reporting held. A stopped service alone is insufficient if another mechanism can restart it.
- Preserve exclusion across coordinator exit, controller restart and host reboot; boot ordering and durable admission controls must be tested. Never automatically reopen on timeout.
- Preserve pre-existing stopped/disabled services and maintenance state. Release only changes owned by this operation. Record release intent before reopening; verify final state and persist positive release evidence. Partial release requires independent review.
- Missing or contradictory evidence never authorizes mutation or release. No automatic takeover or cleanup of unresolved records.

## Implementation gates

A: protocol contract and pure validation. B: authenticated local transport and adapter. C: infrastructure controller, durable journal and service admission/drain integration. D: supervised service and timer, isolated real-host tests including crash/reboot, concurrent deployment, unauthorized peers, partial release and pre-existing service state. No default binding or automatic enablement before acceptance.

## Acceptance

Actual HTTP drain, scheduler and queue exclusion, restart prevention, durable recovery, peer authentication, service ownership and release evidence must be demonstrated on a disposable host. Unit tests and Laravel maintenance mode cannot establish these guarantees.

## Experimental PHP transport (OR-04.11B)

One request per Unix stream connection. The client sends compact JSON followed by LF and half-closes its write side. The controller must return one compact JSON response followed by LF and close the connection. Maximum response 4096 bytes. Request fields: version, action, operation_id, nonce. Response adds state and echoes the nonce (64 lowercase hexadecimal characters). No duplicate keys or trailing data.

The client requires Linux sockets and a PHP SO_PEERCRED implementation returning an array with integer uid. Availability varies by PHP build; unsupported builds refuse all exchanges. A root-owned controller and socket under a protected /run directory are required. Controller-side peer authentication is not yet implemented. No default binding is installed. A successful authenticated exchange and real service exclusion have not yet been validated.
