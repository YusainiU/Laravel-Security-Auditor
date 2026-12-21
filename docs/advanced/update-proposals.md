# Automated Composer and npm proposals

The package prepares a local Git commit for administrator review in CI. Use the [production release procedure](../production-remediation.md#deploy-a-reviewed-npm-fix) for a reviewed npm update. The application’s protected deployment workflow must own approval, installation, testing, promotion and recovery. No deployment destination is configured by this package.

## Prepare in an isolated job

Use a fresh disposable Linux clone of a trusted application revision with the auditor installed from its lockfile. Use a dedicated non-root runner, Bash, Git with a job identity, PHP with POSIX, trusted executable paths and private temporary storage. Use a clean job environment with no deployment secrets, inherited npm overrides, production services or shared writable caches. The application must already be configured for isolated CI. Never change a live application's environment to run this command.

Use ordinary tracked files at the repository root, including composer.json and composer.lock. npm projects require both package.json and package-lock.json. Projects with npm workspaces, project .npmrc or shrinkwrap are refused. Check advisory service access and disclosure policy before running.

For bundled Composer packages, declare an exact relative path under `packages/` with a tracked composer.json and a matching path entry in composer.lock. The solver copies just the package metadata. It rejects symlinked inputs, wildcards, absolute paths and changes to the bundled package lock entry. The CI helper checks the metadata against the base commit and allows only root lockfiles in the candidate.

In a newly provisioned CI workspace with default storage paths, run the following. Supply BASE_SHA from the trusted deployment record for the application and target. Use a protected copy of [`bin/proposal-ci`](../../bin/proposal-ci) from the installed package release.

```bash
set -euo pipefail
umask 077
root=storage/app/security-auditor
mkdir -p "$root"/{proposals,composer,composer-cache,npm-cache}
( set -C; : > "$root/deployment.lock" )
candidate=$(bash "$TRUSTED_HELPER" prepare "$BASE_SHA")
if [[ -z "$candidate" ]]; then exit 0; fi
printf '%s\n' "$candidate"
git diff "$BASE_SHA" "$candidate"
```

The helper calls `php artisan security:propose-updates --isolated` once. The flag acknowledges isolation. The runner must enforce it. The command uses a private copy, [Composer partial update](https://getcomposer.org/doc/03-cli.md#update-u-upgrade) with minimal changes and no install, and [npm audit fix](https://docs.npmjs.com/cli/v11/commands/npm-audit/) with package-lock-only, scripts disabled and no force. It refuses incomplete or remaining findings, Auditor changes, manifest changes and source drift. Successful output contains SHA-256 hashes of the inputs and changed locks. Identical proposals cannot overwrite earlier output. Discard the private workspace after retaining the review commit and job evidence.

The helper verifies Git input and output bytes and writes a local commit using a separate index. It leaves HEAD, branches and application files alone. On success stdout is the candidate SHA or empty for a clean project. Any failure stops the job. The existing CI system must retain the commit before the clone expires and present the full diff for administrator review.

## After administrator approval

Require protected approval tied to the repository, target, base SHA and exact candidate SHA. Dismiss approval if any value changes. Protect the workflow and verifier from candidate edits. Retrieve APPROVED_SHA from that approval and CURRENT_SHA independently from the deployment record. Never derive either from user inputs or the candidate itself.

In a fresh checkout of the approved commit with its parent available, before installing dependencies, run the following trusted step.

```bash
set -euo pipefail
bash "$TRUSTED_HELPER" verify "$CURRENT_SHA" "$APPROVED_SHA"
```

This checks Git identity, sole parent, workspace cleanliness and lockfile-only changes. The Git check alone cannot authenticate an administrator. The helper accepts no deployment credentials and performs no network publication.

## Existing server deployment script

Use the server's existing updater for deployment. If the updater pins a specific verifier release, retain that exact verifier on the server. Use the helper from the installed Auditor release for preparation. The additional bundled-package input checks apply to preparation only. Keep preparation and build verification isolated. The following read-only check is for the updater author. It is not a deployment command.

Inside the updater, take its exclusive deployment lock and fetch the reviewed objects into a trusted full clone. Get BASE_SHA and APPROVED_SHA from the protected administrator decision for this application and server. Resolve the actual fetched target independently to its full commit ID. Use a protected copy of the helper outside the candidate checkout. Before maintenance, backup or checkout, run this check from the installation root.

```bash
verified=$(bash "$TRUSTED_HELPER" verify-target "$BASE_SHA" "$APPROVED_SHA" "$target") || exit 1
[[ $verified == "$target" ]] || exit 1
```

Keep the lock through promotion and use only the verified commit ID. Never resolve a moving branch again. The helper requires the installed HEAD to equal the approved base, the target to equal the approved candidate, and the candidate to be a direct child changing only regular lockfiles. It refuses staged or tracked changes and non-ignored untracked files. Ignored runtime files are outside Git verification. Success prints the commit ID and leaves the checkout in place.

The script must independently authenticate the approval, check the deployed release and enforce admission and maintenance ownership. Git checks cannot detect a held application, establish that workers are paused or authorize a migration. A script that requires an operator to confirm these conditions must retain that prompt until equivalent checks are available. Never supply an automatic yes. A preflight outside the updater lock is insufficient.

## Release acceptance

Use these checks when deploying a reviewed lockfile with the existing application release process.

1. Automatically build the exact approved revision from its locks with Composer install and npm ci where applicable. Run application tests, asset build, platform checks and fresh locked audits. Reject changed inputs or any incomplete or failed check.
2. Serialize promotion in the existing deployment workflow. Recheck the target revision, approval and admission under that lock. Refuse unresolved operations, recovery markers and maintenance conflicts. Retain the previous release including assets. Promote only the tested artifact once.
3. Verify the running release, assets and health. On failure demonstrate recovery of the previous release and retain evidence. Keep traffic blocked until the deployed runtime and assets pass verification.

Deploy the exact reviewed lockfiles and verified build.

## Experimental signed administrator review

Use this optional review workflow only in an isolated rehearsal. For production, use protected approval in the application release workflow above. The deployment account and the installed Git repository are trusted. Use a dedicated full clone, a clean process environment and an updater lock. The web account, build jobs and candidate must have no write access to the updater, deployed tree, Git metadata or approval policy. Use a separate administrator signing key. Keep the private key off the server.

For the signed workflow, the deployment account must own a private `.git/security-auditor` directory (0700) containing two regular files (0600).

- `target` contains a unique application and installation identifier such as `example-app-staging-01`. Use a different identifier on every installation. Never copy the policy to another target.
- `allowed_signers` contains the verified administrator public key in OpenSSH format, for example `administrator ssh-ed25519 PUBLIC_KEY_BASE64`. Restrict this file to explicitly authorized keys. Do not use wildcard principals. For the approved solo-operator custody criterion, follow the [signed owner attestation procedure](https://github.com/YusainiU/Laravel-Security-Auditor/blob/v1.0.0/docs/production-acceptance.md#solo-operator-key-custody).

Under the updater lock, resolve the review branch independently, check the deployed base, and run `php artisan security:deployment-lock --check-admission`. Require exit 0 and exactly `auditor-preflight-clear-v1`. The command requires the shared lock file, a private live-recovery workspace and current Auditor tables. It checks maintenance, recovery markers and outstanding work. Missing support blocks the signed flow.

The pinned helper accepts `approval-request BASE CANDIDATE RESOLVED` and emits the request on stdout. Store it privately outside the checkout. The administrator must compare the application identifier, base, candidate, timestamp and full diff with the intended change. On the separate administrator workstation, sign the exact file with OpenSSH.

```bash
ssh-keygen -Y sign -f "$ADMIN_KEY" -n security-auditor-update-v1 "$REQUEST"
```

Return the request and its adjacent `.sig` file to the deployment account. Under the same updater lock, repeat the revision and admission checks and run `accept-proposal BASE CANDIDATE RESOLVED ABSOLUTE_REQUEST_PATH`. The helper checks the administrator signature, exact fields and a 15-minute window. An atomic receipt directory under the protected policy records a single acceptance per signed request. Preserve partial receipts on failure. Obtain fresh review after failure or expiry. Keep clocks synchronized.

Acceptance records a decision only. It never switches releases. A later deployment must not treat a saved receipt as a reusable grant. The deployment account must retain the policy and receipt history across restarts. A compromised deployment account is outside this trust boundary.

## Experimental signed execution

Keep production disabled. A recorded decision cannot trigger a deployment. For execution use a fresh `deployment-request BASE CANDIDATE RESOLVED` under the same policy and sign it in the same OpenSSH namespace. Its distinct purpose, `deploy-dependencies-writers-paused-v1`, authorizes the exact dependency deployment and attests that the administrator has paused traffic and all writers and will keep them paused through verification or recovery. Only sign after reviewing the diff, testing the candidate in isolation and confirming the recovery plan. Do not sign if the pause cannot be guaranteed.

The host updater calls `check-deployment BASE CANDIDATE RESOLVED REQUEST` before preparation and `claim-deployment` with the same arguments immediately before promotion. Check is read-only and grants no right to mutate. Claim repeats the Git, signer, target and expiry checks and consumes the approval atomically. Require the exact candidate on stdout and exit 0. Keep exclusive coordination throughout and retain the receipt on every outcome. A failed or interrupted claim requires manual inspection and a fresh decision. These helpers never start deployment themselves.
