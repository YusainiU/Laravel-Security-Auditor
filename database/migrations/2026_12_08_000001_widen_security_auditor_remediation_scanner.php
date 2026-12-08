<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('security_auditor_remediations', function (Blueprint $table) {
            $table->string('scanner', 64)->change();
        });
    }

    public function down(): void
    {
        // Never truncate orchestration history during a downgrade.
        if (\Illuminate\Support\Facades\DB::table('security_auditor_remediations')
            ->whereRaw('LENGTH(scanner) > ?', [20])->exists()) {
            throw new \RuntimeException('Cannot narrow scanner column while longer identifiers exist.');
        }

        Schema::table('security_auditor_remediations', function (Blueprint $table) {
            $table->string('scanner', 20)->change();
        });
    }
};
