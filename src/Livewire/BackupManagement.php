<?php
namespace Simplydigital\SecurityAuditor\Livewire;

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Simplydigital\SecurityAuditor\Reporting\BackupInventory;
use Simplydigital\SecurityAuditor\Models\Remediation;

final class BackupManagement extends Component
{
    public string $search = '';
    public int $page = 1;
    private function authorizeAccess(): void {
        abort_unless(config('security-auditor.web_enabled') && auth()->check(),403);
        Gate::authorize('run-security-audit');
        Gate::authorize('run-security-remediation');
    }
    public function boot(): void { $this->authorizeAccess(); }
    public function updatedSearch(): void { $this->page = 1; }
    public function render() {
        $this->authorizeAccess();
        $inventory = app(BackupInventory::class);
        $root = storage_path('app/security-auditor/backups');
        $ids = array_values(array_filter($inventory->ids($root),fn($id)=>str_contains($id,substr(trim($this->search),0,96))));
        $pages = max(1,(int)ceil(count($ids)/15));
        $page = max(1,min($pages,$this->page));
        $rows = [];
        foreach (array_slice($ids,($page-1)*15,15) as $id) {
            $row = $inventory->inspect($root,$id);
            if ($row) $rows[] = $row;
        }
        $history = Remediation::query()->whereIn('backup_id',array_column($rows,'id'))->get()->keyBy('backup_id');
        return view('security-auditor::livewire.backups',compact('rows','history','page','pages'));
    }
}
