<div class="lsa-dashboard">
    <style>
        .lsa-dashboard { color: #172033; background: #fff; padding: 1.5rem; border-radius: 12px; }
        .lsa-dashboard .lsa-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(140px,1fr)); gap:1rem; margin:1rem 0; }
        .lsa-dashboard .lsa-card { border:1px solid #94a3b8; border-radius:8px; padding:1rem; margin-bottom: .75rem; overflow-wrap:anywhere; }
        .lsa-dashboard .lsa-actions { display:flex; flex-wrap:wrap; gap:.75rem; margin:1rem 0; }
        .lsa-dashboard button { background:#1e40af; color:white; padding:.7rem 1rem; border:0; border-radius:6px; cursor:pointer; }
        .lsa-dashboard button:disabled { opacity:.5; }
        .lsa-dashboard input,.lsa-dashboard select { background:inherit; color:inherit; border:1px solid #94a3b8; padding:.6rem; border-radius:6px; max-width:100%; }
        .lsa-dashboard pre { white-space:pre-wrap; overflow-wrap:anywhere; background:transparent; }
        .lsa-dashboard a { color:#2563eb; text-decoration:underline; }
        .lsa-dashboard summary { cursor:pointer; }
        @media (prefers-color-scheme:dark) {
            .lsa-dashboard { background:#172033; color:#e2e8f0; }
            .lsa-dashboard a { color:#93c5fd; }
            .lsa-dashboard select option { background:#172033; }
        }
    </style>
    <h1>Security Auditor</h1>
    <p role="status">Recovery safety: database and cache status alone do not establish that the application is safe to reopen. The worker operator must independently confirm that the recovery workspace has no unresolved marker.</p>
    @can('run-security-remediation')
        <p><a href="{{ route('security-auditor.history') }}">Remediation History</a> · <a href="{{ route('security-auditor.backups') }}">Backup Management</a></p>
    @endcan
    @can('run-security-remediation')
        <section class="lsa-card">
            <h2>Remediation readiness</h2>
            @if (!app(\Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization::class)->allows(auth()->user()))
                <p>Remediation is disabled or not permitted in this environment.</p>
            @elseif (config('security-auditor.orchestration.enabled') === true)
                @php($automated = app(\Simplydigital\SecurityAuditor\Reporting\OrchestrationServiceReadiness::class)->inspect())
                <p role="status">{{ match ($automated) {
                    'recently_verified' => 'Automated service recently verified; execution checks still required.',
                    'review_required' => 'An active or unresolved operation requires attention.',
                    default => 'Automated remediation unavailable. Contact your infrastructure administrator.',
                } }}</p>
                <p>No automatic fallback to manual execution. Refresh to check recent service evidence.</p>
            @else
                @php($readiness = app(\Simplydigital\SecurityAuditor\Reporting\RemediationReadiness::class)->inspect())
                <p role="status">{{ match ($readiness) {
                    'recently_verified' => 'Worker responded recently; all nine permission checks passed.',
                    'permission_failed' => 'Worker responded, but permission checks failed or are incomplete.',
                    'configuration_required' => 'Queue or shared cache configuration requires administrator attention.',
                    'stale' => 'Worker evidence is stale or invalid.',
                    'unavailable' => 'Worker diagnostics are unavailable.',
                    default => 'No recent worker verification is available.',
                } }}</p>
                <p>Refresh the page to recheck cached evidence. A recent response does not establish current worker availability or safe maintenance conditions.</p>
                <p>Ask your infrastructure administrator to verify the dedicated worker. Manual maintenance and execution preparation remain required.</p>
            @endif
        </section>
    @endcan
    @can('run-security-remediation')
        @php($statusReader = app(\Simplydigital\SecurityAuditor\Reporting\OrchestrationDashboardStatus::class))
        @php($operationId = $remediationId ?: $statusReader->latestId())
        @if ($operationId)
            <section class="lsa-card" wire:poll.5s>
                <h3>Background remediation</h3>
                @if (!$remediationId || config('security-auditor.orchestration.enabled') === true)
                    <p role="status">{{ $statusReader->inspect($operationId) }}</p>
                    <p>The dashboard may be unavailable during maintenance. Consult remediation history after service restoration.</p>
                @else
                    <p>{{ \Illuminate\Support\Facades\Cache::get('security-auditor:job:'.$operationId, 'Status unavailable; check worker and backup.') }}</p>
                @endif
                <p>Job ID: {{ $operationId }}</p>
                <p>Run a new audit after confirmed completion.</p>
            </section>
        @endif
    @endcan
    <p>Read-only dependency audits. PHP runtime CVE verification is not yet available.</p>
    <div class="lsa-actions">
        @foreach (['all' => 'Run all audits', 'composer' => 'Audit Composer', 'npm' => 'Audit NPM', 'php' => 'Inspect PHP'] as $key => $label)
            <button type="button" wire:click="audit('{{ $key }}')" wire:loading.attr="disabled">{{ $label }}</button>
        @endforeach
    </div>
    <p wire:loading role="status">Audit or remediation preview running. Please wait…</p>
    @error('audit') <p role="alert">{{ $message }}</p> @enderror
    @if ($results)
        <div class="lsa-grid">
            <div class="lsa-card">Vulnerability records <h2>{{ count($rows) }}</h2></div>
            <div class="lsa-card">Affected packages <h2>{{ count(array_unique(array_map(fn ($r) => $r['scanner'].':'.$r['package'], $rows))) }}</h2></div>
            @foreach (['critical','high','medium','low','unknown'] as $level)
                <div class="lsa-card">{{ ucfirst($level) }} <h2>{{ count(array_filter($rows, fn ($r) => $r['severity'] === $level)) }}</h2></div>
            @endforeach
        </div>
        @foreach ($results as $name => $result)
            <section class="lsa-card">
                <h2>{{ strtoupper($name) }} — {{ $result['status'] }}</h2>
                @if (!empty($result['versions']))
                    <p>Node.js: {{ $result['versions']['node'] }} · npm: {{ $result['versions']['npm'] }}</p>
                @endif
                @if ($result['status'] !== 'issues found')
                    @foreach ($result['findings'] as $finding)
                        <p>{{ is_string($finding) ? $finding : json_encode($finding) }}</p>
                    @endforeach
                @endif
                @if ($name === 'composer' && !empty($result['findings']['abandoned']))
                    <h3>Abandoned packages</h3>
                    <pre>{{ json_encode($result['findings']['abandoned'], JSON_PRETTY_PRINT) }}</pre>
                @endif
            </section>
        @endforeach
        <h2>Remediation</h2>
        <section class="lsa-card">
            <p>Preview first. Authorized Composer updates are queued for a dedicated offline worker; npm remains preview-only.</p>
            @if (collect($rows)->contains('scanner', 'composer'))
                <h3>Composer remediation</h3>
                <button type="button" wire:click="previewRemediation('composer')" wire:loading.attr="disabled">Remediate Composer vulnerabilities — preview</button>
                <pre>php artisan security:fix --composer</pre>
            @endif
            @if (collect($rows)->contains('scanner', 'npm'))
                <h3>NPM remediation preview</h3>
                <p>Deploy reviewed npm lockfile changes with the application asset build.</p>
                <button type="button" wire:click="previewRemediation('npm')" wire:loading.attr="disabled">Remediate NPM vulnerabilities — preview</button>
                <pre>php artisan security:fix --npm</pre>
            @endif
        </section>
        @if ($preview)
            <section class="lsa-card" role="status">
                <h3>Remediation preview</h3>
                <p>{{ $preview['status'] }}</p>
                @if (isset($preview['operations']))
                    <pre>{{ \Simplydigital\SecurityAuditor\Reporting\ResolutionPlan::display($preview['operations']) }}</pre>
                @else
                    <pre>{{ $preview['output'] }}</pre>
                @endif
                @if (isset($preview['operations']) && $previewFingerprint && $previewNonce && app(\Simplydigital\SecurityAuditor\Authorization\RemediationAuthorization::class)->allows(auth()->user()))
                    @can('run-security-remediation')
                        @if (config('security-auditor.orchestration.enabled') === true)
                            <button type="button" wire:click="applyRemediation" wire:confirm="Submit approved Composer updates for automated execution? The application may become temporarily unavailable." wire:loading.attr="disabled" @disabled(app(\Simplydigital\SecurityAuditor\Reporting\OrchestrationServiceReadiness::class)->inspect() !== 'recently_verified')>Submit automated remediation</button>
                        @else
                        <button type="button" wire:click="applyRemediation" wire:confirm="Queue Composer updates? Stop the dedicated worker before submission, quiesce application processes and enter file-based maintenance mode before execution." wire:loading.attr="disabled">Queue approved Composer remediation</button>
                        @endif
                    @endcan
                @endif
                <p>Preview does not apply updates. Review changes before applying.</p>
            </section>
        @endif
        <h2>Vulnerability details</h2>
        <p>Composer counts individual advisories; NPM counts vulnerability records by package. Versions shown are from lock files, not verified installed files.</p>
        <div class="lsa-actions">
            <label>Search <input type="search" wire:model.live.debounce.300ms="search" placeholder="Package, title or CVE"></label>
            <label>Severity <select wire:model.live="severity">
                @foreach (['all','critical','high','medium','low','info','unknown'] as $level)
                    <option value="{{ $level }}">{{ ucfirst($level) }}</option>
                @endforeach
            </select></label>
        </div>
        @forelse ($filtered as $row)
            <article class="lsa-card">
                <h3>{{ $row['package'] }} — {{ ucfirst($row['severity']) }}</h3>
                <p>{{ $row['title'] }}</p>
                <p>{{ $row['id'] }} · {{ strtoupper($row['scanner']) }}</p>
                <p>Locked version: {{ $row['installed'] }}</p>
                @if ($row['date']) <p>Reported: {{ $row['date'] }}</p> @endif
                @if ($row['url']) <p><a href="{{ $row['url'] }}" target="_blank" rel="noopener noreferrer">Security advisory</a></p> @endif
                <details><summary>Affected versions</summary><p>{{ $row['range'] }}</p></details>
                @if ($row['scanner'] === 'composer' && preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $row['package']))
                    <details><summary>Preview remediation (terminal only)</summary>
                        <p>Review proposed updates and test before applying. Patched version not independently verified.</p>
                        <pre>composer update {{ $row['package'] }} --with-all-dependencies --dry-run</pre>
                    </details>
                @elseif ($row['scanner'] === 'npm')
                    <details><summary>Remediation information</summary><pre>{{ json_encode($row['fix'], JSON_PRETTY_PRINT) }}</pre><p>Review with npm audit fix --dry-run in development.</p></details>
                @endif
                <details><summary>Raw advisory JSON</summary><pre>{{ json_encode($row['raw'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) }}</pre></details>
            </article>
        @empty
            <p>No vulnerability records match the current filters. Review scanner status above before concluding that the application is secure.</p>
        @endforelse
    @else
        <p>Select an audit to begin.</p>
    @endif
</div>
