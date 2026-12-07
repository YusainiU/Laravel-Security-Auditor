<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('security_auditor_service_observations', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('observed_at');
            $table->string('result',32);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_auditor_service_observations');
    }
};
