<?php
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || !$app->isDownForMaintenance() || config('security-auditor.remediation.enabled')!==false || config('database.default')!=='sqlite') throw new RuntimeException('Requires disposable local maintenance-mode SQLite host.');
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Simplydigital\SecurityAuditor\SecurityAuditorServiceProvider;
use Simplydigital\SecurityAuditor\Livewire\SecurityDashboard;
config(['security-auditor.web_enabled'=>true,'session.driver'=>'array','cache.default'=>'array']);
(new SecurityAuditorServiceProvider($app))->boot();
Route::getRoutes()->refreshNameLookups();
Route::getRoutes()->refreshActionLookups();
$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
// Bypass maintenance middleware only in this process; keep the actual auth and gate middleware.
$app->instance(\Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::class,new class {
    public function handle($request,$next) { return $next($request); }
});
function check(bool $ok,string $label): void {
    if (!$ok) { fwrite(STDERR,'FAIL: '.$label.PHP_EOL); exit(1); }
    echo 'PASS: '.$label.PHP_EOL;
}
$counts=fn()=>array_map(fn($table)=>\Illuminate\Support\Facades\DB::table($table)->count(),['jobs','failed_jobs','security_auditor_remediations']);
$before=$counts();
foreach (['/security-auditor','/security-auditor/history','/security-auditor/backups'] as $uri) {
    auth()->forgetGuards();
    $request=Request::create($uri,'GET',[],[],[],['HTTP_ACCEPT'=>'application/json']);
    $response=$kernel->handle($request);
    check($response->getStatusCode()===401,'Guest HTTP denied '.$uri);
    $kernel->terminate($request,$response);
}
$model=config('auth.providers.users.model');
if (!is_string($model) || !is_subclass_of($model,\Illuminate\Database\Eloquent\Model::class)) {
    fwrite(STDERR,"FAIL: Host Eloquent user model unavailable\n"); exit(1);
}
$user=new $model();
$user->forceFill(['id'=>987654321,'demo_expires_at'=>null,'is_super_admin'=>false,'is_admin'=>false]);
// Unsaved fixture: no user account is created or persisted.
Gate::define('run-security-audit',fn()=>false);
Gate::define('run-security-remediation',fn()=>false);
foreach (['/security-auditor','/security-auditor/history','/security-auditor/backups'] as $uri) {
    auth()->forgetGuards();
    auth()->shouldUse('web');
    auth()->guard('web')->setUser($user);
    $request=Request::create($uri,'GET',[],[],[],['HTTP_ACCEPT'=>'application/json']);
    $response=$kernel->handle($request);
    check($response->getStatusCode()===403,'Unauthorized HTTP denied '.$uri.' (HTTP '.$response->getStatusCode().')');
    $kernel->terminate($request,$response);
}
check($counts()===$before,'HTTP denials create no jobs or remediation records');
