# Production application integration

Install the reviewed Auditor release through the application's normal deployment process. Review published configuration and database migrations separately from dependency-only proposals. Begin with auditing and [restrict dashboard access](web-dashboard.md#configure-administrator-access) to trusted operators.

## Choose a deployment workflow

| Application layout | Dependency update workflow |
|---|---|
| Physical checkout and canonical local storage | Use [opt-in production Composer remediation](production-remediation.md) if the installation meets its maintenance, permission, coordination and recovery requirements. Commit successful lockfile changes through review so later releases retain the fix. |
| Immutable releases, a symlinked current release or shared symlinked storage | Leave the in-place Composer worker disabled. Review lockfile changes, build a new release and deploy it through the application's existing workflow. |
| Any layout with npm assets | Approve a reviewed [lockfile proposal](advanced/update-proposals.md), build from the exact approved revision in protected CI and deploy matching assets through the application release process. |

Protect approval and build inputs from candidate changes. If the final release revision or either lockfile differs from the reviewed proposal, review and approve the final deployment again. Treat a merge to an automatically deployed branch as a potential activation.

## Verify the installation

- Rehearse on a disposable equivalent with the intended PHP runtimes, queue, cache and storage layout. Record the package, application and configuration revisions, account identities, approval and evidence location. Keep live credentials and data outside the rehearsal.
- Confirm the web identity can read the runtime files and cannot write or replace the application, dependencies, trusted executables, deployment lock or recovery evidence. Check effective permissions on parent directories as well as on the files.
- Serialize remediation, release activation and recovery with the same lock where the in-place worker is enabled. Keep traffic and competing writers stopped through promotion and verification. Recheck approval, lock ownership and unresolved recovery under the lock.
- Verify the expected running revision on the intended HTTPS origin and application path. Test application health and login, reload PHP workers as appropriate and compare served assets with the reviewed build. Use an uncached response that identifies the running release. A redirect or cached HTTP 200 cannot establish which release is serving.
- Retain the previous release, matching lockfiles and assets, and protected application and database backups. Rehearse recovery under the same lock and verify the restored runtime before reopening. For first-time adoption, verify that the previous release can run against any shared database schema after Auditor migrations. Preserve approval and recovery evidence after acknowledgement.

Keep package installation and authorization to enable production mutation as separate decisions. Follow the [production runbook](production-remediation.md#installation-acceptance) before enabling the Composer worker.
