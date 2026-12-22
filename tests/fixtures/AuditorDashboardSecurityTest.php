<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Simplydigital\SecurityAuditor\Livewire\SecurityDashboard;
use Simplydigital\SecurityAuditor\Models\Remediation;
use Simplydigital\SecurityAuditor\Jobs\RemediateComposer;
use Simplydigital\SecurityAuditor\Reporting\PreviewApproval;
use Simplydigital\SecurityAuditor\Reporting\RemediationSnapshot;
use Simplydigital\SecurityAuditor\Reporting\ResolutionPlan;
use Tests\TestCase;

/** Explicit opt-in; copy into the disposable INT15 host only. */
final class AuditorDashboardSecurityTest extends TestCase
{
    private string $fingerprint;
    private bool $ready = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_AUDITOR_INT15') !== '1') {
            $this->markTestSkipped('Explicit INT15 opt-in required.');
        }
        $this->assertSame('Security-Auditor-INT15', basename(base_path()));
        $this->assertTrue(app()->environment(['local', 'testing']));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(base_path('database/database.sqlite'), config('database.connections.sqlite.database'));
        $this->assertSame('database', config('cache.default'));
        $this->assertSame('database', config('queue.default'));
        $this->assertFalse((bool) config('security-auditor.remediation.allow_production'));
        $this->assertTrue(app()->isDownForMaintenance());
        $this->assertTrue((bool) config('security-auditor.web_enabled'));
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, Remediation::count());
        $this->assertSame('v3.31.0', \Composer\InstalledVersions::getPrettyVersion('twig/twig'));
        $this->fingerprint = RemediateComposer::fingerprint();
        $this->ready = true;
        // Only bypass maintenance middleware inside the in-process HTTP test.
        $this->withoutMiddleware(PreventRequestsDuringMaintenance::class);
        if (!Route::has('login')) {
            Route::get('/int15-test-login', fn () => 'Login')->name('login');
        }
    }

    protected function tearDown(): void
    {
        try {
            if ($this->ready) {
                $this->assertSame($this->fingerprint, RemediateComposer::fingerprint());
                $this->assertSame(0, DB::table('jobs')->count());
                $this->assertSame(0, Remediation::count());
            }
        } finally {
            parent::tearDown();
        }
    }

    private function user(string $role): User
    {
        return User::where('email', $role.'@example.test')->firstOrFail();
    }

    private function preview(string $role = 'administrator')
    {
        $component = Livewire::actingAs($this->user($role))
            ->test(SecurityDashboard::class)
            ->call('previewRemediation', 'composer')
            ->assertSet('preview.status', 'Dry-run completed.');
        $this->assertSame($this->fingerprint, $component->get('previewFingerprint'));
        $this->assertSame((string) $this->user($role)->id, $component->get('previewUser'));
        $this->assertGreaterThan(time(), $component->get('previewExpiresAt'));
        $this->assertLessThanOrEqual(time()+300, $component->get('previewExpiresAt'));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $component->get('previewNonce'));
        $before = RemediationSnapshot::versions(base_path('composer.lock'));
        $after = $before;
        $after['twig/twig'] = 'v3.31.1';
        ResolutionPlan::assertMatches($component->get('resolutionPlan'), $before, $after);
        return $component;
    }

    private function binding($component): array
    {
        return array_map(fn ($name) => $component->get($name), [
            'previewUser', 'previewFingerprint', 'previewScope', 'resolutionPlan', 'previewExpiresAt',
        ]);
    }

    public function test_guest_redirected(): void
    {
        $this->get('/security-auditor')->assertRedirect(route('login'));
    }

    public function test_unauthorized_route_denied(): void
    {
        $this->actingAs($this->user('unauthorized'))->get('/security-auditor')->assertForbidden();
    }

    public function test_auditor_route_allowed(): void
    {
        $this->actingAs($this->user('auditor'))->get('/security-auditor')->assertOk()->assertSee('Security Auditor');
    }

    public function test_disabled_component_denied(): void
    {
        config(['security-auditor.web_enabled'=>false]);
        Livewire::actingAs($this->user('administrator'))->test(SecurityDashboard::class)->assertForbidden();
    }

    public function test_actual_composer_audit(): void
    {
        $component = Livewire::actingAs($this->user('auditor'))->test(SecurityDashboard::class)
            ->call('audit','composer')->assertSee('twig/twig');
        $this->assertSame(7, RemediationSnapshot::count($component->get('results')['composer']));
    }

    public function test_unsupported_scanner_denied(): void
    {
        Livewire::actingAs($this->user('administrator'))->test(SecurityDashboard::class)
            ->call('audit','invalid')->assertStatus(422);
    }

    public function test_occupied_audit_lock(): void
    {
        $lock = Cache::lock('security-auditor:web-audit',60);
        $this->assertTrue($lock->get());
        try {
            Livewire::actingAs($this->user('administrator'))->test(SecurityDashboard::class)
                ->call('audit','composer')->assertHasErrors('audit')->assertSet('results',[]);
            $this->assertTrue($lock->isOwnedByCurrentProcess());
        } finally {
            $lock->release();
        }
    }

    public function test_valid_preview(): void
    {
        $this->preview()->assertSee('Upgrading twig/twig (v3.31.0 => v3.31.1)')->assertSee('Queue approved Composer remediation');
    }

    public function test_missing_preview_denied(): void
    {
        Livewire::actingAs($this->user('administrator'))->test(SecurityDashboard::class)
            ->call('applyRemediation')->assertStatus(422);
    }

    public function test_consumed_preview_denied(): void
    {
        $component = $this->preview();
        (new PreviewApproval(Cache::store()))->consume(
            $component->get('previewNonce'), $this->binding($component),
            (string) $this->user('administrator')->id, $this->fingerprint
        );
        $component->call('applyRemediation')->assertStatus(422);
    }

    public function test_expired_cache_approval_denied(): void
    {
        $component = $this->preview();
        $this->travel(301)->seconds();
        try {
            $component->call('applyRemediation')->assertStatus(422);
        } finally {
            $this->travelBack();
        }
    }

    public function test_audit_only_user_cannot_apply(): void
    {
        $this->preview('auditor')->assertDontSee('Queue approved Composer remediation')
            ->call('applyRemediation')->assertForbidden();
    }

    public function test_different_authorized_user_cannot_apply(): void
    {
        $component = $this->preview();
        $this->actingAs($this->user('remediator'));
        $component->call('applyRemediation')->assertStatus(422);
    }

    public function test_locked_property_tampering(): void
    {
        $this->withoutExceptionHandling();
        $component = Livewire::actingAs($this->user('administrator'))->test(SecurityDashboard::class);
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        $component->set('previewFingerprint', str_repeat('a',64));
    }

    public function test_unavailable_automation_does_not_dispatch_manual_job(): void
    {
        config(['security-auditor.orchestration.enabled'=>true]);
        Livewire::actingAs($this->user('administrator'))->test(SecurityDashboard::class)
            ->call('applyRemediation')->assertStatus(422);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, Remediation::count());
    }

    public function test_audit_only_user_cannot_submit_automation(): void
    {
        config(['security-auditor.orchestration.enabled'=>true]);
        Livewire::actingAs($this->user('auditor'))->test(SecurityDashboard::class)
            ->call('applyRemediation')->assertForbidden();
    }

    public function test_status_reader_denies_audit_only_user(): void
    {
        $this->actingAs($this->user('auditor'));
        $reader = app(\Simplydigital\SecurityAuditor\Reporting\OrchestrationDashboardStatus::class);
        $this->assertNull($reader->latestId());
        $this->assertSame($reader::message(null), $reader->inspect((string) \Illuminate\Support\Str::uuid()));
    }

    public function test_invalid_retry_after_denied(): void
    {
        $component = $this->preview();
        config(['queue.connections.database.retry_after'=>90]);
        $component->call('applyRemediation')->assertStatus(422);
    }
}
