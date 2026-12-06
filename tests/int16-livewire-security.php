<?php
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || !$app->isDownForMaintenance() || config('security-auditor.remediation.enabled')!==false || config('database.default')!=='sqlite') throw new RuntimeException('Requires disposable local maintenance-mode SQLite host.');
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Simplydigital\SecurityAuditor\Livewire\SecurityDashboard;
config(['security-auditor.web_enabled'=>true,'session.driver'=>'array','cache.default'=>'array']);
(new \Simplydigital\SecurityAuditor\SecurityAuditorServiceProvider($app))->boot();
\Illuminate\Support\Facades\Route::getRoutes()->refreshNameLookups();
$app->instance(\Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::class,new class {
    public function handle($request,$next) { return $next($request); }
});
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
$model=config('auth.providers.users.model');
$user=new $model();
$user->forceFill(['id'=>987654321,'demo_expires_at'=>null,'is_super_admin'=>false,'is_admin'=>false]);
$allowed=true;
Gate::define('run-security-audit',function() use (&$allowed){return $allowed;});
Gate::define('run-security-remediation',fn()=>false);
$counts=fn()=>array_map(fn($table)=>DB::table($table)->count(),['jobs','failed_jobs','security_auditor_remediations']);
$before=$counts();
$hashes=fn()=>[hash_file('sha256',base_path('composer.json')),hash_file('sha256',base_path('composer.lock'))];
$initial=$hashes();
$mount=fn()=>Livewire::actingAs($user)->test(SecurityDashboard::class);
$mount()->set('search','synthetic')->assertSet('search','synthetic');
echo "PASS: Authorized Livewire update control\n";
$mount()->call('applyRemediation')->assertStatus(403);
echo "PASS: Disabled Livewire apply denied\n";
foreach (['previewNonce','previewFingerprint','previewUser','previewScope','resolutionPlan','remediationId','previewExpiresAt','results','preview'] as $property) {
    $component=$mount();
    $value=match($property){'previewExpiresAt'=>time()+300,'results','preview'=>['synthetic'=>true],default=>'synthetic'};
    $rejected=false;
    try { $component->set($property,$value); }
    catch (\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException) { $rejected=true; }
    check($rejected,'Locked Livewire property rejected '.$property);
}
$component=$mount();
$allowed=false;
$component->call('applyRemediation')->assertStatus(403);
echo "PASS: Revoked audit permission denies Livewire update\n";
check($counts()===$before,'Livewire tests create no jobs or remediation records');
check($hashes()===$initial,'Livewire tests preserve manifests');
