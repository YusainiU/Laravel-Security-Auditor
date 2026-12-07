<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::table('security_auditor_orchestrations', function (Blueprint $table) {
            $table->boolean('host_release_intent')->default(false);
        });
    }
    public function down(): void {
        if (DB::table('security_auditor_orchestrations')->exists()) {
            throw new \RuntimeException('Orchestration evidence must be preserved.');
        }
        Schema::table('security_auditor_orchestrations', function (Blueprint $table) {
            $table->dropColumn('host_release_intent');
        });
    }
};
