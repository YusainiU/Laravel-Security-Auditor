# Laravel Security Auditor — agent instructions

## Scope and workflow
- This is `simplydigital/laravel-security-auditor`, a reusable Composer library, not a standalone Laravel application. PHP ^8.3, Illuminate 12/13, Symfony Process 7.2/8, optional Livewire 4 dashboard. Preserve supported host compatibility.
- Read docs/HANDOVER.md when available, docs/development/TESTING.md and current security architecture before changes. Inspect git status, branch, recent commits and existing tests. Treat historical notes as evidence, not current commands.
- Work on the existing development branch unless the operator approves another. Preserve unrelated changes. Combine related implementation and regression work into coherent milestones; run local tests yourself when safe. Report blockers, changed files, commands, exit codes and remaining risks. Follow the Git and GitHub workflow below.
- WSL is a development environment; host applications are launched with `composer run dev` where configured. Do not assume Apache/systemd or a production topology locally. Distinguish package root from host application root. Never edit installed vendor copies as the canonical source.

## Continuous autonomous development

- Use continuous autonomous development by default for every approved development package. Maintain a task list with completed, outstanding and blocked work. Carry out authorized implementation, builds, diagnostics, regression testing, fixes and documentation. Move directly to the next outstanding task without waiting for a continuation prompt.
- If a check fails, diagnose it, correct in-scope defects and rerun the affected checks. Continue independent work while a check or authorization is pending. Share progress, remaining tasks and updated estimates during the same turn.
- End the turn only when the approved package is complete or no authorized work can advance because operator input or explicit approval is required. Report the exact blocker and the work already verified.
- Apply all project security safeguards, including SECURITY-REQUIREMENTS.md where present. Obtain explicit approval before destructive testing, changes to actual Windows policies, privilege elevation, merging into main, or publishing a release. Treat the approved disposable fixture as reusable unless the operator requests retirement.

## Security invariants
- Verify production-mode package behavior in isolated Laravel fixtures. Live remediation defaults off and requires separate owner approval and installation acceptance. Never bypass environment restrictions or change APP_ENV to evade them.
- Preserve fail-closed authorization, separate audit/remediation/rollback gates, queue isolation, subprocess environment sanitization, trusted executable paths, private cache directories, atomic locks, revision checks, snapshot integrity and recovery evidence.
- Never expose credentials, read or print secret values unnecessarily, use chmod 777, run as root, or grant web workers write access to source/vendor. No destructive database commands, real dependency mutation, rollback, migrations or maintenance-mode changes outside an explicitly approved disposable host.
- Preserve historical records and explicit administrative acknowledgement; acknowledgement is not proof of successful rollback. Never silently clear recovery markers, ownership or locks. Verify maintenance ownership before reopening a fixture or an independently authorized installation.
- Verification must not mutate live dependencies; distinguish read-only inspection, staged recovery and actual apply. Never report success based solely on a UI message.

## Completion
- Add regression coverage for every behavioral fix. Run applicable package tests, syntax checks and isolated Laravel fixture checks. Do not weaken assertions to pass tests. Update package docs and handover with evidence. Record installation prerequisites separately from package completion.

## Response and Presentation Standards

Present development results in a clear, professional and structured format.

- Use descriptive Markdown headings.
- Use tables for test results and comparisons.
- Use checklists for development milestones.
- Use status indicators: ✅ Passed, ❌ Failed, ⚠️ Warning, ⏳ Pending.
- Summarise terminal output instead of displaying lengthy raw logs.
- Provide clickable references to modified source files.
- Present a concise summary of completed work.
- Clearly identify outstanding issues and required user actions.
- Use Mermaid diagrams for architectural explanations where appropriate.
- Generate standalone HTML reports when detailed graphical presentation is beneficial.

At the end of each development milestone, provide:

1. Executive summary
2. Completed changes
3. Modified files
4. Test results
5. Outstanding issues
6. Release readiness
7. Recommended next steps

Avoid unnecessary repetition and lengthy unstructured responses.

## Git and GitHub Workflow

- Always identify the current development branch before making changes.
- Preserve existing uncommitted user changes.
- Never develop directly on main without explicit approval.
- Complete related development tasks together.
- Run relevant tests before committing.
- Review all changes for security and unintended modifications.
- Use existing standing approval for routine commits and pushes within the approved development branch. Obtain explicit approval for release tags and publication when the operator has not already authorized that release.
- Use descriptive commit messages.
- Push only to the approved development branch.
- Never force-push or rewrite Git history.
- Never merge into main without explicit approval.
- Report the commit SHA, branch name, test results and push status.
- Verify that the remote branch contains the completed commit.

## Mandatory Project Scope Boundary

This repository develops a standalone, reusable
Laravel security auditing and automated remediation
package.

Package development must not depend on access to
external production infrastructure.

Production deployment, remote SSH access,
application-specific acceptance testing, GitHub
branch protection changes and deployment workflow
modifications are outside the development scope
unless explicitly authorised by the project owner.

Production-specific requirements must be documented
as installation prerequisites rather than package
development blockers.

Use local and isolated environments for package
development and verification.

Preserve necessary security safeguards.

Do not expand the agreed project scope without
explicit approval from the project owner.
