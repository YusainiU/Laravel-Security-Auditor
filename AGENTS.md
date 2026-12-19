# Laravel Security Auditor — agent instructions

## Scope and workflow
- This is `simplydigital/laravel-security-auditor`, a reusable Composer library, not a standalone Laravel application. PHP ^8.3, Illuminate 12/13, Symfony Process 7.2/8, optional Livewire 4 dashboard. Preserve supported host compatibility.
- Read docs/HANDOVER.md, docs/ROADMAP.md, docs/TESTING.md and current security architecture before changes. Inspect git status, branch, recent commits and existing tests. Treat historical notes as evidence, not current commands.
- Work on the existing development branch unless the operator approves another. Preserve unrelated changes. Combine related implementation and regression work into coherent milestones; run local tests yourself when safe. Report blockers, changed files, commands, exit codes and remaining risks. Follow the Git and GitHub workflow below.
- WSL is a development environment; host applications are launched with `composer run dev` where configured. Do not assume Apache/systemd or a production topology locally. Distinguish package root from host application root. Never edit installed vendor copies as the canonical source.

## Continuous autonomous development

- Use continuous autonomous development by default for every approved development package. Maintain a task list with completed, outstanding and blocked work. Carry out authorized implementation, builds, diagnostics, regression testing, fixes and documentation. Move directly to the next outstanding task without waiting for a continuation prompt.
- If a check fails, diagnose it, correct in-scope defects and rerun the affected checks. Continue independent work while a check or authorization is pending. Share progress, remaining tasks and updated estimates during the same turn.
- End the turn only when the approved package is complete or no authorized work can advance because operator input or explicit approval is required. Report the exact blocker and the work already verified.
- Apply all project security safeguards, including SECURITY-REQUIREMENTS.md where present. Obtain explicit approval before destructive testing, changes to actual Windows policies, privilege elevation, merging into main, or publishing a release. Use isolated local fixtures for development. The retained non-production host, its timer, backups and recovery evidence are outside this project scope.

## Resource-efficient autonomous development

- Finish existing objectives first. Batch related implementation, tests, documentation and verification. Reuse existing code, architecture and test infrastructure. Prefer targeted, maintainable changes and avoid speculative features, refactoring or extra phases.
- Inspect relevant files with targeted searches. Avoid broad rescans, rereading unchanged files, repeated diagnostics and lengthy output. Keep explanations concise and maintain a short development checkpoint for resuming work.
- Start from the checkpoint and repository status. Take the shortest safe path through authorized, reversible work without waiting for routine confirmation. Respect sandbox and approval requirements. Seek operator intervention for destructive actions, required privileges or credentials, major architecture decisions, production deployment, security-sensitive approvals or persistent failures that cannot be resolved efficiently.
- Run targeted tests during development and full regressions at meaningful milestones. Reuse passing results when subsequent changes cannot affect them. Diagnose failures systematically. Usage limits never justify weaker assertions, skipped required checks or compromised security, data integrity, access controls, backup, recovery, rollback, production stability or maintainability.
- Use bounded batches with clear exit criteria. When the operator sets an allowance target, use it for the active session and check actual usage at meaningful checkpoints if available. Avoid invented estimates. Ask the operator to check `/status` when needed. Preserve progress and report concrete blockers when work becomes unexpectedly complex.
- For resource-limited milestones, report the work completed, files changed, verification results, outstanding issues, Git commit details when applicable and the next action. Keep the report concise.

## Security invariants
- Production remediation may be developed and tested locally. It defaults off and requires explicit activation approval before live use. Keep the actual APP_ENV and enforce host authorization, reviewed changes and production worker safeguards.
- Preserve fail-closed authorization, separate audit/remediation/rollback gates, queue isolation, subprocess environment sanitization, trusted executable paths, private cache directories, atomic locks, revision checks, snapshot integrity and recovery evidence.
- Never expose credentials, read or print secret values unnecessarily, use chmod 777, run as root, or grant web workers write access to source/vendor. Use isolated local fixtures for mutation tests. Never run live dependency mutation, rollback, migrations or maintenance changes without separate operator approval.
- Preserve historical records and explicit administrative acknowledgement; acknowledgement is not proof of successful rollback. Never silently clear recovery markers, ownership or locks. Verify host maintenance ownership before release; do not bring up a host held down by another operator.
- Verification must not mutate live dependencies; distinguish read-only inspection, staged recovery and actual apply. Never report success based solely on a UI message.

## Completion
- Add regression coverage for every behavioral fix; run applicable package tests and syntax checks, then approved isolated host checks. Do not weaken assertions to pass tests. Update current docs and handover with evidence. Stop at genuine safety or environment blockers.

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

## Quality Assurance and Model Escalation

Resource conservation must never take precedence over correctness, security, data integrity or application stability.

When operating with a more resource-efficient model:

- Follow the existing architecture and established implementation patterns.
- Verify assumptions against the actual source code.
- Do not invent APIs, configuration options, methods or dependencies.
- Consider edge cases, failure conditions and backward compatibility.
- Review all modified code before declaring implementation complete.
- Add appropriate regression tests for every significant bug fix.
- Do not weaken existing tests to obtain successful results.
- Do not treat passing tests as conclusive evidence of security or correctness.
- Avoid speculative fixes and repeated unsuccessful implementation attempts.

If a task involves complex architectural decisions, security boundaries, concurrency, transaction integrity, authentication, authorisation, destructive operations, backup, rollback or production recovery, assess whether the current model and reasoning effort are sufficient.

If greater reasoning capability is required, stop at a safe checkpoint and recommend switching to GPT-6.2-Astra or increasing reasoning effort.

Preserve sufficient context so development can resume without repeating previous work.

For significant security-sensitive milestones, recommend an independent review using a stronger model before merging or releasing the changes.

The objective is to reduce unnecessary resource consumption, not to reduce engineering standards.
