<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Upgrade only while all coordinators are stopped.
        if (DB::table('security_auditor_orchestrations')
            ->whereNotIn('state', ['requested', 'completed', 'refused'])->exists()) {
            throw new RuntimeException('Resolve active orchestration before migration.');
        }
        Schema::table('security_auditor_orchestrations', function (Blueprint $table) {
            $table->unsignedTinyInteger('active_slot')->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (DB::table('security_auditor_orchestrations')->exists()) {
            throw new RuntimeException('Orchestration evidence must be preserved.');
        }
        Schema::table('security_auditor_orchestrations', function (Blueprint $table) {
            $table->dropUnique(['active_slot']);
            $table->dropColumn('active_slot');
        });
    }
};
