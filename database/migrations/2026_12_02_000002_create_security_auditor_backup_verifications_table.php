<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('security_auditor_backup_verifications',function(Blueprint $table) {
            $table->string('backup_id',96)->primary();
            $table->string('status',32);
            $table->string('actor',191);
            $table->timestamp('checked_at');
        });
    }
    public function down(): void {
        Schema::dropIfExists('security_auditor_backup_verifications');
    }
};
