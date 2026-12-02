<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('security_auditor_retention_settings',function(Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('max_age_days')->default(30);
            $table->unsignedInteger('max_count')->default(10);
            $table->unsignedBigInteger('max_bytes')->default(2147483648);
            $table->unsignedInteger('min_verified')->default(2);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('security_auditor_retention_settings'); }
};
