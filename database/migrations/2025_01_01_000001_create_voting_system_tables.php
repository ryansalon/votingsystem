<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user')) {
            Schema::create('user', function (Blueprint $table) {
                $table->increments('user_id');
                $table->string('username', 100)->unique();
                $table->string('email', 150)->unique();
                $table->string('password_hash', 255);
                $table->string('role', 20)->default('staff');
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('institute')) {
            Schema::create('institute', function (Blueprint $table) {
                $table->increments('institute_id');
                $table->string('institute_name', 150);
                $table->string('program_name', 150);
                $table->unique(['institute_name', 'program_name'], 'uq_institute_program');
            });
        }

        if (!Schema::hasTable('student')) {
            Schema::create('student', function (Blueprint $table) {
                $table->string('student_id', 20)->primary();
                $table->string('first_name', 100);
                $table->string('middle_name', 100)->nullable()->default('');
                $table->string('last_name', 100);
                $table->string('institute_name', 150);
                $table->string('program_name', 150);
                $table->unsignedTinyInteger('year_level');
                $table->string('school_year', 20);
                $table->string('semester', 20);
                $table->string('password_hash', 255);
                $table->string('status', 20)->default('pending');
                $table->timestamp('created_at')->useCurrent();

                $table->index(['school_year', 'semester', 'status'], 'idx_student_term_status');
                $table->index('institute_name', 'idx_student_institute');
            });
        }

        if (!Schema::hasTable('election')) {
            Schema::create('election', function (Blueprint $table) {
                $table->increments('election_id');
                $table->string('name', 200);
                $table->text('description')->nullable();
                $table->dateTime('start_at');
                $table->dateTime('end_at');
                $table->string('status', 20)->default('inactive');
                $table->unsignedInteger('user_id')->nullable();
                $table->string('school_year', 20);
                $table->string('semester', 20);
                $table->timestamp('created_at')->useCurrent();

                $table->index(['start_at', 'end_at'], 'idx_election_window');
                $table->index(['school_year', 'semester'], 'idx_election_sy_sem');
                $table->foreign('user_id')->references('user_id')->on('user')->nullOnDelete();
            });
        }

        if (!Schema::hasTable('positions')) {
            Schema::create('positions', function (Blueprint $table) {
                $table->increments('position_id');
                $table->string('position_name', 100)->unique();
                $table->text('description')->nullable();
                $table->unsignedInteger('seats')->default(1);
                $table->unsignedInteger('sort_order')->default(99);
            });
        }

        if (!Schema::hasTable('party')) {
            Schema::create('party', function (Blueprint $table) {
                $table->increments('party_id');
                $table->string('party_name', 150)->unique();
                $table->string('acronym', 20)->unique();
                $table->text('platform_text')->nullable();
            });
        }

        if (!Schema::hasTable('candidate')) {
            Schema::create('candidate', function (Blueprint $table) {
                $table->increments('candidate_id');
                $table->string('student_id', 20);
                $table->unsignedInteger('position_id');
                $table->unsignedInteger('party_id')->nullable();
                $table->unsignedInteger('election_id');
                $table->text('platform_text')->nullable();
                $table->string('photo_url', 255)->default('uploads/default.png');
                $table->boolean('approved')->default(false);

                $table->unique(['student_id', 'election_id'], 'uq_candidate_student_election');
                $table->index(['election_id', 'position_id', 'approved'], 'idx_candidate_validation');
                $table->foreign('student_id')->references('student_id')->on('student')->cascadeOnDelete();
                $table->foreign('position_id')->references('position_id')->on('positions')->cascadeOnDelete();
                $table->foreign('party_id')->references('party_id')->on('party')->nullOnDelete();
                $table->foreign('election_id')->references('election_id')->on('election')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('ballot')) {
            Schema::create('ballot', function (Blueprint $table) {
                $table->increments('ballot_id');
                $table->unsignedInteger('election_id');
                $table->string('student_id', 20);
                $table->dateTime('submitted_at')->useCurrent();
                $table->string('signature_hash', 128);

                $table->unique(['election_id', 'student_id'], 'uq_ballot_election_student');
                $table->foreign('election_id')->references('election_id')->on('election')->cascadeOnDelete();
                $table->foreign('student_id')->references('student_id')->on('student')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('vote')) {
            Schema::create('vote', function (Blueprint $table) {
                $table->increments('vote_id');
                $table->unsignedInteger('ballot_id');
                $table->unsignedInteger('position_id');
                $table->unsignedInteger('candidate_id');
                $table->dateTime('cast_at')->useCurrent();

                $table->unique(['ballot_id', 'position_id'], 'uq_vote_ballot_position');
                $table->index('candidate_id', 'idx_vote_candidate');
                $table->foreign('ballot_id')->references('ballot_id')->on('ballot')->cascadeOnDelete();
                $table->foreign('position_id')->references('position_id')->on('positions')->cascadeOnDelete();
                $table->foreign('candidate_id')->references('candidate_id')->on('candidate')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('pending_requests')) {
            Schema::create('pending_requests', function (Blueprint $table) {
                $table->increments('id');
                $table->string('action_type', 20);
                $table->string('target_table', 64);
                $table->string('target_id', 64)->nullable();
                $table->longText('request_data');
                $table->unsignedInteger('requested_by');
                $table->string('status', 20)->default('pending');
                $table->unsignedInteger('approved_by')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->index(['status', 'created_at'], 'idx_pending_status');
                $table->foreign('requested_by')->references('user_id')->on('user')->cascadeOnDelete();
                $table->foreign('approved_by')->references('user_id')->on('user')->nullOnDelete();
            });
        }

        if (!Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->string('user_type', 20);
                $table->string('title', 150);
                $table->text('message');
                $table->string('type', 32)->default('info');
                $table->unsignedInteger('related_id')->nullable();
                $table->string('related_type', 64)->nullable();
                $table->boolean('is_read')->default(false);
                $table->timestamp('created_at')->useCurrent();

                $table->index(['user_type', 'user_id', 'created_at'], 'idx_notifications_user');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('pending_requests');
        Schema::dropIfExists('vote');
        Schema::dropIfExists('ballot');
        Schema::dropIfExists('candidate');
        Schema::dropIfExists('party');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('election');
        Schema::dropIfExists('student');
        Schema::dropIfExists('institute');
        Schema::dropIfExists('user');
    }
};
