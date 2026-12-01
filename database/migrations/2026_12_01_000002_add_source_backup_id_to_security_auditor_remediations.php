<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('security_auditor_remediations',fn(Blueprint $table)=>$table->string('source_backup_id',96)->nullable());
    }
    public function down(): void {
        Schema::table('security_auditor_remediations',fn(Blueprint $table)=>$table->dropColumn('source_backup_id'));
    }
};
