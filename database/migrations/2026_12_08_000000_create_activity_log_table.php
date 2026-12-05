<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only: who did what to which record. Actor and subject are kept as
        // snapshots (id + name/label) instead of foreign keys, so removing a member
        // or a product never rewrites or breaks the history.
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name', 255)->nullable();
            $table->string('action', 20);
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_label', 200);
            $table->json('changes');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'id']);
            $table->index(['tenant_id', 'subject_type', 'subject_id']);
            $table->index(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION activity_log_is_immutable() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'activity_log is append-only: % is not allowed', TG_OP;
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER activity_log_immutable
                    BEFORE UPDATE OR DELETE ON activity_log
                    FOR EACH ROW EXECUTE FUNCTION activity_log_is_immutable();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS activity_log_is_immutable()');
        }
    }
};
