<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('security_auditor_remediations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id', 191);
            $table->string('scanner', 20);
            $table->string('status', 32)->index();
            $table->string('message', 255)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('before_count')->nullable();
            $table->unsignedInteger('after_count')->nullable();
            $table->unsignedInteger('recovery_count')->nullable();
            $table->json('package_changes')->nullable();
            $table->string('backup_id', 36)->nullable();
            $table->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('security_auditor_remediations');
    }
};
