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
<p>Read-only Composer manifest backups. Verification compares files with locally recorded checksums; it does not establish authenticity or recoverability.</p>
<label>Backup ID <input wire:model.live.debounce.350ms="search" maxlength="96" type="search"></label>
<button wire:click="$refresh">Refresh and verify</button>
<div style="overflow-x:auto"><table><thead><tr><th>Backup ID</th><th>Directory modified</th><th>Size</th><th>Integrity</th><th>Remediation</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>{{ $row['id'] }}<details><summary>File checksums</summary>@foreach($row['files'] as $name=>$file)<p>{{ $name }} ({{ $file['bytes'] }} bytes)<br>{{ $file['sha256'] }}</p>@endforeach</details></td>
<td>{{ $row['modified'] ? date('Y-m-d H:i:s',$row['modified']) : 'Unknown' }}</td><td>{{ number_format($row['bytes']/1024,2) }} KiB</td><td>{{ ucfirst($row['status']) }}</td><td>{{ $history->get($row['id'])?->status ?? 'No linked record' }}</td></tr>
@empty<tr><td colspan="5">No matching readable backup directories.</td></tr>@endforelse
</tbody></table></div>
<button wire:click="$set('page', {{ max(1,$page-1) }})" @disabled($page<=1)>Previous</button> Page {{ $page }} of {{ $pages }} <button wire:click="$set('page', {{ min($pages,$page+1) }})" @disabled($page >= $pages)>Next</button>
</section>
</div>
