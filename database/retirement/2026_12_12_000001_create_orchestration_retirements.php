<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

// Optional offline feature. Do not require trigger privileges for ordinary installs.
return new class extends Migration {
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if (!in_array($driver, ['sqlite','mysql','mariadb'], true)) {
            throw new RuntimeException('Retirement storage requires SQLite or MySQL-compatible triggers.');
        }
        Schema::create('security_auditor_retirements', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->uuid('operation_id')->primary();
            $table->uuid('remediation_id')->unique();
            $table->string('baseline_id', 64)->unique();
            $table->longText('evidence');
            $table->text('approval');
            $table->string('signature', 128);
            $table->string('review_key', 64);
        });
        $table = DB::connection()->getQueryGrammar()->wrapTable('security_auditor_retirements');
        foreach (['UPDATE','DELETE'] as $action) {
            $trigger = DB::connection()->getQueryGrammar()->wrapTable('auditor_retirement_no_'.strtolower($action));
            $refuse = $driver === 'sqlite'
                ? "BEGIN SELECT RAISE(ABORT, 'Retirement evidence is append only'); END"
                : "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Retirement evidence is append only'";
            DB::statement("CREATE TRIGGER $trigger BEFORE $action ON $table FOR EACH ROW $refuse");
        }
        if ($driver === 'sqlite') {
            // SQLite REPLACE can otherwise bypass DELETE triggers when recursive triggers are off.
            $trigger = DB::connection()->getQueryGrammar()->wrapTable('auditor_retirement_no_replace');
            DB::statement("CREATE TRIGGER $trigger BEFORE INSERT ON $table
                WHEN EXISTS (SELECT 1 FROM $table WHERE rowid = NEW.rowid OR operation_id = NEW.operation_id
                    OR remediation_id = NEW.remediation_id OR baseline_id = NEW.baseline_id)
                BEGIN SELECT RAISE(ABORT, 'Retirement evidence is append only'); END");
        }
        // MySQL DDL can commit partially. Install the required timestamp only after all guards.
        Schema::table('security_auditor_retirements', function (Blueprint $table) {
            $table->timestamp('recorded_at');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve retirement evidence and write protections.');
    }
};
