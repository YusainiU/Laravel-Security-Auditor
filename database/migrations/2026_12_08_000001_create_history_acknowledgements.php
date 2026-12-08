<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('security_auditor_history_acknowledgements', function (Blueprint $table) {
            $table->uuid('remediation_id')->primary();
            $table->text('original_message');
            $table->string('baseline_backup_id', 96);
            $table->string('baseline_fingerprint', 64);
            $table->text('reason');
            $table->string('operator');
            $table->timestamp('acknowledged_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_auditor_history_acknowledgements');
    }
};
