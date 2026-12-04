<div class="lsa-history">
<style>
.lsa-history {color:#172033;background:#fff;padding:1rem;border-radius:12px;overflow-wrap:anywhere}
.lsa-history .cards {display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px}
.lsa-history .panel {border:1px solid #94a3b8;border-radius:8px;padding:1rem;margin:1rem 0}
.lsa-history .scroll {overflow-x:auto}
.lsa-history table {border-collapse:collapse;width:100%;text-align:left}
.lsa-history th,.lsa-history td {padding:.65rem;border-bottom:1px solid #94a3b8;vertical-align:top}
.lsa-history input,.lsa-history select,.lsa-history button {font:inherit;padding:.5rem;border:1px solid #94a3b8;border-radius:6px;background:inherit;color:inherit}
.lsa-history button {cursor:pointer}
.lsa-history a {color:#2563eb}
@media(prefers-color-scheme:dark){.lsa-history {background:#172033;color:#e2e8f0}.lsa-history a{color:#93c5fd}.lsa-history option{background:#172033}}
</style>
<a href="{{ route('security-auditor.dashboard') }}">Back to Security Auditor</a>
<p><a href="{{ route('security-auditor.backups') }}">Backup Management</a></p>
<h1>Remediation History</h1>
<p>Read-only background Composer remediation records. Counts exclude abandoned packages.</p>
@if ($counts->get('interrupted',0)+$counts->get('recovery_failed',0)+$counts->get('recovered',0)>0 || file_exists(storage_path('app/security-auditor/live-recovery/pending.json')) || is_link(storage_path('app/security-auditor/live-recovery/pending.json')))
<div class="panel" role="alert"><strong>Unresolved recovery evidence</strong><p>Keep affected applications offline and workers stopped until independent recovery and operator review are complete. Do not retry remediation or delete recovery evidence.</p></div>
@endif
<div class="cards">
@foreach (['Total'=>$counts->sum(),'Completed'=>$counts->get('completed',0),'Recovered'=>$counts->get('recovered',0),'Reconciled'=>$counts->get('reconciled',0),'Rolled back'=>$counts->get('rolled_back',0),'Recovery failed'=>$counts->get('recovery_failed',0),'Queued / running'=>$counts->get('queued',0)+$counts->get('running',0)] as $label=>$count)
<div class="panel">{{ $label }}<h2>{{ $count }}</h2></div>
@endforeach
</div>
<div class="panel">
<label>Exact job, user or backup ID <input type="search" maxlength="191" wire:model.live.debounce.350ms="search"></label>
<label>Status <select wire:model.live="status"><option value="all">All statuses</option>
@foreach ($statuses as $state)<option value="{{ $state }}">{{ ucfirst(str_replace('_',' ',$state)) }}</option>@endforeach
</select></label>
<button type="button" wire:click="$refresh">Refresh</button>
<p wire:loading role="status">Loading history…</p>
<div class="scroll"><table>
<thead><tr><th>Requested</th><th>User ID</th><th>Status</th><th>Before → after</th><th>Duration</th><th>Details</th></tr></thead>
<tbody>
@forelse ($records as $record)
<tr wire:key="history-{{ $record->id }}">
<td>{{ $record->created_at }}</td><td>{{ $record->user_id }}</td>
<td>{{ ucfirst(str_replace('_',' ',$record->status)) }}</td>
<td>{{ $record->before_count ?? 'Unknown' }} → {{ $record->after_count ?? 'Unknown' }}</td>
<td>{{ $record->started_at && $record->finished_at ? (int) $record->started_at->diffInSeconds($record->finished_at, true).' s' : '—' }}</td>
<td><button type="button" wire:click="showRecord('{{ $record->id }}')">View</button></td>
</tr>
@empty<tr><td colspan="6">No matching remediation records.</td></tr>@endforelse
</tbody></table></div>
<nav aria-label="History pages">
<button type="button" wire:click="previousPage" @disabled($records->onFirstPage())>Previous</button>
Page {{ $records->currentPage() }} of {{ $records->lastPage() }}
<button type="button" wire:click="nextPage" @disabled(!$records->hasMorePages())>Next</button>
</nav>
</div>
@if ($selected)
<section class="panel" aria-label="Remediation details">
<h2>Remediation details</h2><button type="button" wire:click="closeRecord">Close</button>
<dl>
@foreach (['Job ID'=>$selected->id,'User ID'=>$selected->user_id,'Scanner'=>$selected->scanner,'Status'=>$selected->status,'Message'=>$selected->message,'Started'=>$selected->started_at,'Finished'=>$selected->finished_at,'Before'=>$selected->before_count,'After attempted update'=>$selected->after_count,'Recovery audit count'=>$selected->recovery_count,'Source backup ID'=>$selected->source_backup_id,'Backup ID'=>$selected->backup_id] as $label=>$value)
<dt><strong>{{ $label }}</strong></dt><dd>{{ $value ?? 'Unavailable' }}</dd>
@endforeach
</dl>
<h3>Application verification</h3>
@php($verification = $selected->verification ?? [])
@foreach (['Baseline'=>$verification['baseline'] ?? [], 'Recovery'=>$verification['recovery'] ?? [], 'After'=>$verification['after'] ?? (isset($verification['status']) ? $verification : [])] as $label=>$test)
<p>{{ $label }}: {{ $test['status'] ?? 'Not recorded' }} · Exit: {{ $test['exit_code'] ?? '—' }} · Duration: {{ $test['duration_ms'] ?? '—' }} ms</p>
@endforeach
@if (isset($verification['reconciliation']))
<h3>Recovery reconciliation</h3>
@php($review = $verification['reconciliation'])
<dl>
@foreach (['Snapshot'=>$review['snapshot'] ?? null,'Verified at'=>$review['verified_at'] ?? null,'Previous status'=>$review['previous_status'] ?? null,'Queue cleaned at'=>$review['queue_cleaned_at'] ?? null,'Removed job ID'=>$review['removed_job']['id'] ?? null,'Removed job attempts'=>$review['removed_job']['attempts'] ?? null,'Removed payload SHA-256'=>$review['removed_job']['payload_sha256'] ?? null,'Review finished at'=>$review['review_finished_at'] ?? null] as $label=>$value)
<dt><strong>{{ $label }}</strong></dt><dd>{{ $value ?? 'Not recorded' }}</dd>
@endforeach
</dl>
<p>Queue cleanup: {{ ($review['queue_cleanup_pending'] ?? null) === false ? 'Recorded complete' : 'Pending or unknown' }}.</p>
<p>Reconciliation is not authorization to return the application to service.</p>
@endif
<h3>Attempted locked package changes</h3>
<p>These changes may have been rolled back. They do not prove the currently installed versions.</p>
<div class="scroll"><table><thead><tr><th>Package</th><th>Before</th><th>After</th></tr></thead><tbody>
@forelse ($selected->package_changes ?? [] as $package=>$change)
<tr><td>{{ $package }}</td><td>{{ $change['before'] ?? 'Not present' }}</td><td>{{ $change['after'] ?? 'Not present' }}</td></tr>
@empty<tr><td colspan="3">No changes recorded.</td></tr>@endforelse
</tbody></table></div>
</section>
@endif
</div>
