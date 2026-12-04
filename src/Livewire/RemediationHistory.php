<?php
namespace Simplydigital\SecurityAuditor\Livewire;

use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;
use Simplydigital\SecurityAuditor\Models\Remediation;

final class RemediationHistory extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = 'all';
    #[\Livewire\Attributes\Locked]
    public ?string $selectedId = null;

    private function authorizeHistory(): void
    {
        abort_unless(config('security-auditor.web_enabled') && auth()->check(), 403);
        Gate::authorize('run-security-audit');
        Gate::authorize('run-security-remediation');
    }

    public function boot(): void { $this->authorizeHistory(); }
    public function updatedSearch(): void { $this->resetPage(); $this->selectedId = null; }
    public function updatedStatus(): void { $this->resetPage(); $this->selectedId = null; }

    public function showRecord(string $id): void
    {
        $this->authorizeHistory();
        abort_unless(\Illuminate\Support\Str::isUuid($id), 404);
        $this->selectedId = Remediation::query()->findOrFail($id)->id;
    }

    public function closeRecord(): void { $this->authorizeHistory(); $this->selectedId = null; }

    public function render()
    {
        $this->authorizeHistory();
        $statuses = ['queued','running','completed','rolled_back','recovery_failed','refused','busy','no_action','stopped','dispatch_failed','interrupted','recovered','reconciled'];
        $query = Remediation::query();
        if (in_array($this->status, $statuses, true)) $query->where('status', $this->status);
        $search = substr(trim($this->search), 0, 191);
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('id', $search)->orWhere('user_id', $search)->orWhere('backup_id', $search);
            });
        }
        $records = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(15);
        $counts = Remediation::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total','status');
        $selected = $this->selectedId ? Remediation::query()->find($this->selectedId) : null;
        return view('security-auditor::livewire.history', compact('records','counts','statuses','selected'));
    }
}
