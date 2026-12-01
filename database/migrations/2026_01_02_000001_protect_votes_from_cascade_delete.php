<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (!in_array($driver, ['mysql', 'mariadb'], true) || !Schema::hasTable('vote')) {
            return;
        }

        $fks = DB::select(
            "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'vote'
               AND COLUMN_NAME = 'candidate_id'
               AND REFERENCED_TABLE_NAME = 'candidate'"
        );

        foreach ($fks as $fk) {
            DB::statement("ALTER TABLE `vote` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
        }

        DB::statement(
            'ALTER TABLE `vote`
             ADD CONSTRAINT `fk_vote_candidate_restrict`
             FOREIGN KEY (`candidate_id`) REFERENCES `candidate` (`candidate_id`)
             ON DELETE RESTRICT'
        );
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if (!in_array($driver, ['mysql', 'mariadb'], true) || !Schema::hasTable('vote')) {
            return;
        }

        $fks = DB::select(
            "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'vote'
               AND COLUMN_NAME = 'candidate_id'
               AND REFERENCED_TABLE_NAME = 'candidate'"
        );

        foreach ($fks as $fk) {
            DB::statement("ALTER TABLE `vote` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
        }

        DB::statement(
            'ALTER TABLE `vote`
             ADD CONSTRAINT `vote_candidate_id_foreign`
             FOREIGN KEY (`candidate_id`) REFERENCES `candidate` (`candidate_id`)
             ON DELETE CASCADE'
        );
    }
};
