<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Removing a member who recorded stock movements runs ON DELETE SET NULL on
     * stock_movements.user_id, which is an UPDATE and was refused by the append-only
     * trigger (HTTP 500 when removing the member). The trigger now lets exactly that
     * change through (author cleared, every other column identical) and keeps
     * refusing every other UPDATE and every DELETE.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION stock_movements_are_immutable() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE'
                    AND OLD.user_id IS NOT NULL
                    AND NEW.user_id IS NULL
                    AND (to_jsonb(NEW) - 'user_id') = (to_jsonb(OLD) - 'user_id') THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'stock_movements is append-only: % is not allowed', TG_OP;
            END;
            $$ LANGUAGE plpgsql;
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION stock_movements_are_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'stock_movements is append-only: % is not allowed', TG_OP;
            END;
            $$ LANGUAGE plpgsql;
            SQL);
    }
};
