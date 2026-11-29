<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        $isMysql = in_array($driver, ['mysql', 'mariadb'], true);

        // 0. Legacy MySQL column parity upgrades (safe no-ops on fresh installs)
        if ($isMysql) {
            if (Schema::hasTable('student')) {
                DB::statement("ALTER TABLE `student` MODIFY `status` VARCHAR(20) NOT NULL DEFAULT 'pending'");
                if (!Schema::hasColumn('student', 'created_at')) {
                    Schema::table('student', function (Blueprint $table) {
                        $table->timestamp('created_at')->nullable()->useCurrent();
                    });
                }
            }
            if (Schema::hasTable('election')) {
                DB::statement("ALTER TABLE `election` MODIFY `status` VARCHAR(20) NOT NULL DEFAULT 'inactive'");
                if (!Schema::hasColumn('election', 'description')) {
                    Schema::table('election', function (Blueprint $table) {
                        $table->text('description')->nullable();
                    });
                }
            }
            if (Schema::hasTable('positions') && !Schema::hasColumn('positions', 'description')) {
                Schema::table('positions', function (Blueprint $table) {
                    $table->text('description')->nullable();
                });
            }
        }

        // 1. Separate voter participation ledger (enforces 1 ballot per student with zero link to ballot/vote)
        if (!Schema::hasTable('voter_participation')) {
            Schema::create('voter_participation', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('election_id');
                $table->string('student_id', 20);
                $table->dateTime('voted_at')->useCurrent();

                $table->unique(['election_id', 'student_id'], 'uq_participation_election_student');
                $table->index('student_id', 'idx_participation_student');
            });
        }

        // 2. Backfill existing ballot participation records before stripping student_id from ballot
        if (Schema::hasTable('ballot') && Schema::hasColumn('ballot', 'student_id')) {
            $existingBallots = DB::table('ballot')
                ->whereNotNull('student_id')
                ->select(['election_id', 'student_id', 'submitted_at'])
                ->get();

            foreach ($existingBallots as $row) {
                DB::table('voter_participation')->insertOrIgnore([
                    'election_id' => $row->election_id,
                    'student_id' => $row->student_id,
                    'voted_at' => $row->submitted_at ?? now(),
                ]);
            }
        }

        // 3. Add anonymous receipt_code and strip student_id from ballot for true DB-level ballot secrecy
        if (Schema::hasTable('ballot')) {
            if (!Schema::hasColumn('ballot', 'receipt_code')) {
                Schema::table('ballot', function (Blueprint $table) {
                    $table->string('receipt_code', 16)->nullable();
                });

                $rows = DB::table('ballot')->whereNull('receipt_code')->get(['ballot_id', 'signature_hash']);
                foreach ($rows as $row) {
                    $code = strtoupper(substr((string)($row->signature_hash ?: bin2hex(random_bytes(8))), 0, 12));
                    if (DB::table('ballot')->where('receipt_code', $code)->exists()) {
                        $code = strtoupper(substr(bin2hex(random_bytes(8)), 0, 12));
                    }
                    DB::table('ballot')->where('ballot_id', $row->ballot_id)->update(['receipt_code' => $code]);
                }

                Schema::table('ballot', function (Blueprint $table) {
                    $table->unique('receipt_code', 'uq_ballot_receipt_code');
                });
            }

            // Add election_id-leading index BEFORE dropping uq_ballot_election_student so InnoDB FKs on election_id stay backed
            $this->addIndexIfMissing('ballot', 'idx_ballot_election_submitted', ['election_id', 'submitted_at']);

            if (Schema::hasColumn('ballot', 'student_id')) {
                if ($isMysql) {
                    $fks = DB::select(
                        "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ballot'
                           AND COLUMN_NAME = 'student_id' AND REFERENCED_TABLE_NAME IS NOT NULL"
                    );
                    foreach ($fks as $fk) {
                        DB::statement("ALTER TABLE `ballot` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
                    }

                    $indexes = DB::select(
                        "SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ballot'
                           AND COLUMN_NAME = 'student_id' AND INDEX_NAME <> 'PRIMARY'"
                    );
                    foreach ($indexes as $idx) {
                        DB::statement("ALTER TABLE `ballot` DROP INDEX `{$idx->INDEX_NAME}`");
                    }

                    Schema::table('ballot', function (Blueprint $table) {
                        $table->dropColumn('student_id');
                    });
                } else {
                    Schema::table('ballot', function (Blueprint $table) {
                        $table->dropForeign(['student_id']);
                        $table->dropUnique('uq_ballot_election_student');
                        $table->dropColumn('student_id');
                    });
                }
            }
        }

        // 4. Composite index on vote for fast tally aggregation
        if (Schema::hasTable('vote')) {
            $this->addIndexIfMissing('vote', 'idx_vote_cand_pos', ['candidate_id', 'position_id']);
        }

        // 5. Anti-bandwagon live tally visibility toggle on election
        if (Schema::hasTable('election') && !Schema::hasColumn('election', 'show_live_tally')) {
            Schema::table('election', function (Blueprint $table) {
                $table->boolean('show_live_tally')->default(false);
            });
        }

        // 6. Immutable security & administrative audit log (never stores ballot picks)
        if (!Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->increments('id');
                $table->string('actor_id', 64)->nullable();
                $table->string('actor_role', 32);
                $table->string('actor_label', 150)->nullable();
                $table->string('action', 100);
                $table->string('target_type', 64)->nullable();
                $table->string('target_id', 64)->nullable();
                $table->longText('meta_json')->nullable();
                $table->string('ip_hash', 64)->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->index(['action', 'created_at'], 'idx_audit_action_time');
                $table->index(['actor_role', 'created_at'], 'idx_audit_role_time');
            });
        }

        // 7. Database session & cache tables for multi-user scale (no PHP file-lock contention)
        if (!Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }

        if (!Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration')->index();
            });
        }

        if (!Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('audit_logs');
        if (Schema::hasTable('election') && Schema::hasColumn('election', 'show_live_tally')) {
            Schema::table('election', function (Blueprint $table) {
                $table->dropColumn('show_live_tally');
            });
        }
        Schema::dropIfExists('voter_participation');
    }

    private function addIndexIfMissing(string $table, string $indexName, array $columns): void
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $exists = DB::select(
                'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
                [$table, $indexName]
            );
            if (!empty($exists)) {
                return;
            }
        }
        Schema::table($table, function (Blueprint $t) use ($columns, $indexName) {
            $t->index($columns, $indexName);
        });
    }
};
