<div>
<style>
.lsa-backups {overflow-wrap:anywhere;color:#172033;background:white;padding:1rem;border-radius:12px}
.lsa-backups table {width:100%;border-collapse:collapse;text-align:left}
.lsa-backups td,.lsa-backups th {padding:.75rem;border-bottom:1px solid #94a3b8;vertical-align:top}
.lsa-backups input,.lsa-backups button {font:inherit;padding:.5rem}
@media(prefers-color-scheme:dark){.lsa-backups{background:#172033;color:#e2e8f0}.lsa-backups a{color:#93c5fd}}
</style>
<section class="lsa-backups">
<a href="{{ route('security-auditor.dashboard') }}">Security Auditor</a> · <a href="{{ route('security-auditor.history') }}">Remediation History</a>
<h1>Backup Management</h1>
<p>Backup inventory. Manifest checksums are checked on refresh; dependency contents are not hashed here. Use Verify backup or security:backup-verify for full integrity verification. Results describe the last check only.</p>
<div style="display:flex;flex-wrap:wrap;gap:2rem;margin:1rem 0">
<div><strong>{{ $totalBackups }}</strong><br>Listed backups</div>
<div><strong>{{ number_format($totalBytes/1048576,2) }} MiB</strong><br>Readable file bytes @if($unknownSizes) ({{ $unknownSizes }} unknown sizes) @endif</div>
</div>
<p>Sizes are logical file sizes, not allocated disk blocks. Hidden partial backups are excluded.</p>
<label>Backup ID <input wire:model.live.debounce.350ms="search" maxlength="96" type="search"></label>
<button wire:click="$refresh">Refresh inventory</button>
<div style="overflow-x:auto"><table><thead><tr><th>Backup ID</th><th>Directory modified</th><th>Size</th><th>Backup type</th><th>Manifest integrity</th><th>Snapshot integrity</th><th>Remediation</th><th>Action</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>{{ $row['id'] }}<details><summary>File checksums</summary>@foreach($row['files'] as $name=>$file)<p>{{ $name }} ({{ $file['bytes'] }} bytes)<br>{{ $file['sha256'] }}</p>@endforeach</details></td>
<td>{{ $row['modified'] ? date('Y-m-d H:i:s',$row['modified']) : 'Unknown' }}</td><td>{{ $row['total_bytes'] === null ? 'Unknown' : number_format($row['total_bytes']/1048576,2).' MiB' }}</td><td>{{ ucfirst($row['type']) }} @if($row['linked'])<br>Linked packages present @endif</td><td>{{ ucfirst($row['status']) }}</td><td>{{ ucfirst($row['snapshot_status']) }}</td><td>{{ $history->get($row['id'])?->status ?? 'No linked record' }}</td><td><button wire:click="verifyBackup('{{ $row['id'] }}')" wire:loading.attr="disabled">Verify backup</button> @can('run-security-rollback') @if($row['status']==='verified' && config('security-auditor.rollback.enabled') && config('security-auditor.remediation.enabled') && !app()->environment('production')) <button wire:click="previewRollback('{{ $row['id'] }}')">Preview rollback</button> @endif @endcan @can('run-security-rollback') <button style="color:#b91c1c" wire:click="deleteBackup('{{ $row['id'] }}')" wire:loading.attr="disabled" wire:confirm="Permanently delete this backup? This cannot be undone." @disabled(app()->environment('production') || !config('security-auditor.remediation.enabled'))>Delete</button> @endcan</td></tr>
@empty<tr><td colspan="8">No matching readable backup directories.</td></tr>@endforelse
</tbody></table></div>
<button wire:click="$set('page', {{ max(1,$page-1) }})" @disabled($page<=1)>Previous</button> Page {{ $page }} of {{ $pages }} <button wire:click="$set('page', {{ min($pages,$page+1) }})" @disabled($page >= $pages)>Next</button>
@if($protectedDeletionId)
<div role="alert" style="border:2px solid #b91c1c;padding:1rem;margin:1rem 0">
<strong>Warning: no verified recovery backup will remain</strong>
<p>Deleting {{ $protectedDeletionId }} may leave you unable to recover dependencies after a failed remediation. This action cannot be undone.</p>
<button wire:click="confirmProtectedDeletion" wire:loading.attr="disabled" wire:confirm="I understand that no verified recovery backup may remain. Permanently delete this backup?">Delete anyway</button>
<button wire:click="cancelProtectedDeletion" wire:loading.attr="disabled">Cancel</button>
</div>
@endif
@if($deletionMessage)<p role="status">{{ $deletionMessage }}</p>@endif
@if($verification)
<div role="status" style="padding:1rem;border:1px solid #94a3b8;margin:1rem 0">
<strong>Last verification attempt</strong>
<p>{{ $verification['id'] }} — {{ $verification['status'] }}</p>
<p>{{ $verification['at'] }}. Recheck before relying on this backup.</p>
</div>
@endif
@if($preview)
<h2>Rollback preview</h2><p>Source: {{ $preview['id'] }}. Older dependencies may reintroduce vulnerabilities. Preview is a lock-file comparison, not a Composer solver test.</p>
@foreach($preview['changes'] as $name=>$change)<p>{{ $name }}: {{ $change['before'] ?? 'Absent' }} → {{ $change['after'] ?? 'Absent' }}</p>@endforeach
<button wire:click="applyRollback" wire:loading.attr="disabled" wire:confirm="Restore these manifests and reinstall dependencies? This may reintroduce vulnerabilities.">Queue rollback</button>
@endif
@if($rollback)<div wire:poll.5s><h2>Rollback {{ $rollback->id }}</h2><p>{{ $rollback->status }} — {{ $rollback->message }}</p></div>@endif
</section>
</div>
