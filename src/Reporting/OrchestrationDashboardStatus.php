<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class OrchestrationDashboardStatus
{
    public static function message(?string $state): string
    {
        return match ($state) {
            'requested' => 'Request accepted; awaiting dedicated service.',
            'preparing' => 'Preparing application exclusion.',
            'quiesced' => 'Application exclusion recorded.',
            'executing' => 'Dependency remediation in progress.',
            'verifying' => 'Application verification in progress.',
            'release_pending' => 'Service restoration pending confirmation.',
            'completed' => 'Remediation and host release recorded as completed.',
            'refused' => 'Request refused. Review history before retrying.',
            'retired' => 'Legacy operation retired without confirmed host release. Replacement infrastructure requires separate approval.',
            'review_required' => 'Independent recovery review required. Do not manually reopen services.',
            default => 'Status unavailable. Consult remediation history.',
        };
    }

    public function latestId(): ?string
    {
        if (!config('security-auditor.web_enabled') || !auth()->check()
            || !Gate::allows('run-security-audit') || !Gate::allows('run-security-remediation')) {
            return null;
        }
        try {
            $id = DB::table('security_auditor_orchestrations')->useWritePdo()
                ->where('user_id', (string) auth()->id())
                ->orderByDesc('created_at')->orderByDesc('id')->value('remediation_id');
            return is_string($id) && Str::isUuid($id) ? $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function inspect(string $id): string
    {
        if (!config('security-auditor.web_enabled') || !auth()->check()
            || !Gate::allows('run-security-audit') || !Gate::allows('run-security-remediation')
            || !Str::isUuid($id)) {
            return self::message(null);
        }
        try {
            $state = DB::table('security_auditor_orchestrations')->useWritePdo()
                ->where('remediation_id', $id)->where('user_id', (string) auth()->id())
                ->value('state');
            return self::message(is_string($state) ? $state : null);
        } catch (\Throwable) {
            return self::message(null);
        }
    }
}
