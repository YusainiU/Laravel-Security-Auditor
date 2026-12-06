<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('security_auditor_orchestrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('remediation_id')->unique();
            $table->string('user_id', 191);
            $table->string('state', 32)->index();
            $table->unsignedBigInteger('revision')->default(0);
            $table->string('owner_digest', 64)->nullable();
            $table->string('maintenance_digest', 64)->nullable();
            $table->boolean('owns_maintenance')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Never discard durable operation evidence through a routine rollback.
        if (\Illuminate\Support\Facades\DB::table('security_auditor_orchestrations')->exists()) {
            throw new \RuntimeException('Orchestration evidence exists; preserve and review it before removing storage.');
        }
        Schema::dropIfExists('security_auditor_orchestrations');
    }
};
