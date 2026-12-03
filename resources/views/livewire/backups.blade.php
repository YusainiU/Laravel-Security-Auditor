<div>
<style>
.lsa-backups {--lsa-bg:#fff;--lsa-panel:#f8fafc;--lsa-text:#172033;--lsa-muted:#475569;--lsa-line:#cbd5e1;--lsa-accent:#1d4ed8;--lsa-danger:#b91c1c;--lsa-good:#166534;overflow-wrap:anywhere;color:var(--lsa-text);background:var(--lsa-bg);padding:clamp(.75rem,2vw,1.5rem);border-radius:12px;line-height:1.5}
.lsa-backups * {box-sizing:border-box}
.lsa-backups h1 {font-size:1.65rem;font-weight:700;margin:.5rem 0}
.lsa-backups h2 {font-size:1.2rem;font-weight:650;margin:0 0 .5rem}
.lsa-backups h3 {font-size:1rem;font-weight:650;margin:1rem 0 .5rem}
.lsa-backups p {margin:.5rem 0}
.lsa-backups a {color:var(--lsa-accent);text-decoration:underline}
.lsa-backups .lsa-muted {color:var(--lsa-muted);font-size:.875rem}
.lsa-backups .lsa-nav,.lsa-backups .lsa-toolbar,.lsa-backups .lsa-actions {display:flex;flex-wrap:wrap;align-items:center;gap:.5rem}
.lsa-backups .lsa-nav {gap:1rem;font-size:.875rem}
.lsa-backups .lsa-metrics {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:1rem;margin:1rem 0}
.lsa-backups .lsa-metric,.lsa-backups .lsa-panel {background:var(--lsa-panel);border:1px solid var(--lsa-line);border-radius:10px;padding:1rem;min-width:0}
.lsa-backups .lsa-panel {margin:1rem 0}
.lsa-backups .lsa-metric strong {display:block;font-size:1.5rem;font-variant-numeric:tabular-nums}
.lsa-backups .lsa-toolbar {justify-content:space-between;margin:1rem 0}
.lsa-backups .lsa-scroll {overflow-x:auto;border:1px solid var(--lsa-line);border-radius:8px}
.lsa-backups table {width:100%;border-collapse:collapse;text-align:left;font-size:.875rem}
.lsa-backups th {background:var(--lsa-panel);font-weight:650}
.lsa-backups td,.lsa-backups th {padding:.75rem;border-bottom:1px solid var(--lsa-line);vertical-align:top}
.lsa-backups tbody tr:last-child td {border-bottom:0}
.lsa-backups input,.lsa-backups button {font:inherit;padding:.45rem .7rem;border:1px solid var(--lsa-line);border-radius:6px;color:var(--lsa-text);background:var(--lsa-bg)}
.lsa-backups button {cursor:pointer;font-size:.875rem;font-weight:600}
.lsa-backups button:disabled {opacity:.55;cursor:not-allowed}
.lsa-backups button:focus-visible,.lsa-backups input:focus-visible,.lsa-backups a:focus-visible {outline:2px solid var(--lsa-accent);outline-offset:2px}
.lsa-backups .lsa-primary {background:#1d4ed8;color:#fff;border-color:#1d4ed8}
.lsa-backups .lsa-danger {color:var(--lsa-danger);border-color:var(--lsa-danger)}
.lsa-backups .lsa-tag {display:inline-block;border:1px solid var(--lsa-line);border-radius:5px;padding:.15rem .4rem;font-size:.78rem}
.lsa-backups .lsa-good {color:var(--lsa-good)}
.lsa-backups .lsa-empty {text-align:center;padding:2rem;color:var(--lsa-muted)}
.lsa-backups .lsa-warning {border:2px solid var(--lsa-danger)}
.lsa-backups .lsa-fields {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:1rem;margin:1rem 0}
.lsa-backups .lsa-fields input {width:100%}
@media(prefers-color-scheme:dark){.lsa-backups {--lsa-bg:#172033;--lsa-panel:#202c40;--lsa-text:#e2e8f0;--lsa-muted:#b8c5d6;--lsa-line:#526179;--lsa-accent:#93c5fd;--lsa-danger:#fca5a5;--lsa-good:#86efac}}
</style>
<section class="lsa-backups">
<nav class="lsa-nav" aria-label="Security auditor navigation"><a href="{{ route('security-auditor.dashboard') }}">Security Auditor</a><a href="{{ route('security-auditor.history') }}">Remediation History</a></nav>
<h1>Backup Management</h1>
<p>Backup inventory. Manifest checksums are checked on refresh; dependency contents are not hashed here. Use Verify backup or security:backup-verify for full integrity verification. Results describe the last check only.</p>
<div class="lsa-metrics">
<div class="lsa-metric"><span class="lsa-muted">Listed backups</span><strong>{{ $totalBackups }}</strong></div>
<div class="lsa-metric"><span class="lsa-muted">Readable storage</span><strong>{{ number_format($totalBytes/1048576,2) }} MiB</strong></div>
<div class="lsa-metric"><span class="lsa-muted">Unknown backup sizes</span><strong>{{ $unknownSizes }}</strong></div>
</div>
<p>Sizes are logical file sizes, not allocated disk blocks. Hidden partial backups are excluded.</p>
@can('run-security-rollback')
@if(!app()->environment('production') && config('security-auditor.remediation.enabled'))
<section class="lsa-panel">
<h2>Backup Retention Settings</h2>
<p>Daily cleanup at 03:00 (application scheduler time zone). Keep disabled until isolated retention tests pass. Automatic cleanup never overrides the minimum verified recovery backups.</p>
<form wire:submit="saveRetention">
<label><input type="checkbox" wire:model.live="retentionEnabled"> Enable automatic cleanup</label>
<div class="lsa-fields">
@foreach(['retentionAge'=>['Maximum age (days)',36500],'retentionCount'=>['Maximum backup count',10000],'retentionMiB'=>['Maximum storage (MiB)',1048576],'retentionMinimum'=>['Minimum verified recovery backups',10000]] as $field=>$spec)
<div><label for="{{ $field }}">{{ $spec[0] }}</label><br><input id="{{ $field }}" type="number" min="1" max="{{ $spec[1] }}" step="1" required wire:model.live.blur="{{ $field }}" style="width:100%;box-sizing:border-box"></div>
@endforeach
</div>
@foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
<button class="lsa-primary" type="submit" wire:loading.attr="disabled" wire:confirm="Save retention settings? If enabled, scheduled cleanup can permanently delete eligible backups.">Save settings</button>
<button type="button" wire:click="previewRetention" wire:loading.attr="disabled">Preview cleanup</button>
</form>
@if($retentionMessage)<p role="status">{{ $retentionMessage }}</p>@endif
@if($retentionPlan)
<h3>Dry-run cleanup preview</h3>
<p>Estimated reclaim: {{ number_format($retentionPlan['reclaim_bytes']/1048576,2) }} MiB · Remaining backups: {{ $retentionPlan['remaining_count'] }} · Verified recovery backups: {{ $retentionPlan['remaining_verified'] }}</p>
@if(!$retentionPlan['targets_met'])<p>Some retention targets cannot be met without compromising recovery protection.</p>@endif
<div class="lsa-scroll"><table><thead><tr><th>Backup</th><th>Size (MiB)</th><th>Reasons</th></tr></thead><tbody>
@forelse($retentionPlan['candidates'] as $candidate)
<tr><td>{{ $candidate['id'] }}</td><td>{{ number_format($candidate['bytes']/1048576,2) }}</td><td>{{ implode(', ',$candidate['reasons']) }}</td></tr>
@empty<tr><td colspan="3">No eligible backups.</td></tr>@endforelse
</tbody></table></div>
@if($retentionPlan['protected'])<p>Protected: {{ implode(', ',$retentionPlan['protected']) }}</p>@endif
<p>Preview is not a guarantee of future cleanup eligibility. Settings must be saved separately.</p>
@endif
</section>
@endif
@endcan
<h2>Backup inventory</h2>
<div class="lsa-toolbar"><label>Backup ID <input wire:model.live.debounce.350ms="search" maxlength="96" type="search"></label>
<button wire:click="$refresh" wire:loading.attr="disabled">Refresh inventory</button></div>
<p class="lsa-muted" wire:loading role="status">Processing backup request…</p>
<div class="lsa-scroll"><table><thead><tr><th>Backup ID</th><th>Directory modified</th><th>Size</th><th>Backup type</th><th>Manifest integrity</th><th>Snapshot structure</th><th>Last recorded verification</th><th>Remediation</th><th>Action</th></tr></thead><tbody>
@forelse($rows as $row)
<tr wire:key="backup-{{ $row['id'] }}"><td><strong>{{ $row['id'] }}</strong><details><summary>File checksums</summary>@foreach($row['files'] as $name=>$file)<p>{{ $name }} ({{ $file['bytes'] }} bytes)<br>{{ $file['sha256'] }}</p>@endforeach</details></td>
<td>{{ $row['modified'] ? date('Y-m-d H:i:s',$row['modified']) : 'Unknown' }}</td><td>{{ $row['total_bytes'] === null ? 'Unknown' : number_format($row['total_bytes']/1048576,2).' MiB' }}</td><td>{{ ucfirst($row['type']) }} @if($row['linked'])<br>Linked packages present @endif</td><td><span class="lsa-tag {{ $row['status']==='verified' ? 'lsa-good' : '' }}">{{ ucfirst($row['status']) }}</span></td><td><span class="lsa-tag">{{ ucfirst($row['snapshot_status']) }}</span></td><td>
@php($record = $verificationRecords->get($row['id']))
@if($record)
<span class="lsa-tag">{{ \Simplydigital\SecurityAuditor\Reporting\BackupVerificationService::label($record->status) }}</span>
<p class="lsa-muted">{{ $record->checked_at?->toIso8601String() }} · {{ $record->actor }}</p>
<p class="lsa-muted">Historical result — recheck before use.</p>
@else
<span class="lsa-muted">Never recorded</span>
@endif
</td><td>{{ $history->get($row['id'])?->status ?? 'No linked record' }}</td><td><div class="lsa-actions"><button wire:click="verifyBackup('{{ $row['id'] }}')" wire:loading.attr="disabled">Verify backup</button> @can('run-security-rollback') @if($row['status']==='verified' && app(\Simplydigital\SecurityAuditor\Authorization\RollbackAuthorization::class)->allows(auth()->user())) <button wire:click="previewRollback('{{ $row['id'] }}')">Preview rollback</button> @endif @endcan @can('run-security-rollback') <button class="lsa-danger" wire:click="deleteBackup('{{ $row['id'] }}')" wire:loading.attr="disabled" wire:confirm="Permanently delete this backup? This cannot be undone." @disabled(app()->environment('production') || !config('security-auditor.remediation.enabled'))>Delete</button> @endcan</div></td></tr>
@empty<tr><td colspan="9" class="lsa-empty">No matching readable backup directories.</td></tr>@endforelse
</tbody></table></div>
<div class="lsa-toolbar"><button wire:click="$set('page', {{ max(1,$page-1) }})" @disabled($page<=1)>Previous</button> Page {{ $page }} of {{ $pages }} <button wire:click="$set('page', {{ min($pages,$page+1) }})" @disabled($page >= $pages)>Next</button></div>
@if($protectedDeletionId)
<div role="alert" class="lsa-panel lsa-warning">
<strong>Warning: no verified recovery backup will remain</strong>
<p>Deleting {{ $protectedDeletionId }} may leave you unable to recover dependencies after a failed remediation. This action cannot be undone.</p>
<button class="lsa-danger" wire:click="confirmProtectedDeletion" wire:loading.attr="disabled" wire:confirm="I understand that no verified recovery backup may remain. Permanently delete this backup?">Delete anyway</button>
<button wire:click="cancelProtectedDeletion" wire:loading.attr="disabled">Cancel</button>
</div>
@endif
@if($deletionMessage)<p role="status">{{ $deletionMessage }}</p>@endif
@if($verification)
<div role="status" class="lsa-panel">
<strong>Last verification attempt</strong>
<p>{{ $verification['id'] }} — {{ $verification['status'] }}</p>
<p>{{ $verification['at'] }}. Recheck before relying on this backup.</p>
@if(!($verification['persisted'] ?? false))<p role="alert">Verification record not saved.</p>@endif
</div>
@endif
@if($preview && app(\Simplydigital\SecurityAuditor\Authorization\RollbackAuthorization::class)->allows(auth()->user()))
<div class="lsa-panel"><h2>Rollback preview</h2><p>Source: {{ $preview['id'] }}. Older dependencies may reintroduce vulnerabilities. Preview is a lock-file comparison, not a Composer solver test.</p>
@foreach($preview['changes'] as $name=>$change)<p>{{ $name }}: {{ $change['before'] ?? 'Absent' }} → {{ $change['after'] ?? 'Absent' }}</p>@endforeach
<button wire:click="applyRollback" wire:loading.attr="disabled" wire:confirm="Queue rollback? Stop the dedicated worker before submission, quiesce application processes, and enter file-based maintenance mode before execution. Older dependencies may reintroduce vulnerabilities.">Queue rollback</button></div>
@endif
@if($rollback)<div class="lsa-panel" wire:poll.5s><h2>Rollback {{ $rollback->id }}</h2><p>{{ $rollback->status }} — {{ $rollback->message }}</p></div>@endif
</section>
</div>
