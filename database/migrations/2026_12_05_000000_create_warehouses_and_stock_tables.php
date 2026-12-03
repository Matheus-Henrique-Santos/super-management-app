<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // Short internal code shown on screens and reports ("MATRIZ", "CD-SUL").
            $table->string('code', 12);
            $table->string('name', 100);
            $table->string('city', 100)->nullable();
            $table->char('state', 2)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
        });

        // Current balance per product and warehouse: a cache of the ledger, only
        // written by StockLedger inside the same transaction as the movement.
        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->bigInteger('quantity')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'warehouse_id']);
            $table->index(['tenant_id', 'warehouse_id']);
        });

        // Append-only ledger: the source of truth for every balance.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            // Signed: positive brings stock in, negative takes it out.
            $table->bigInteger('quantity');
            $table->bigInteger('balance_after');
            $table->string('reason', 255)->nullable();
            // Both legs of a transfer share this id.
            $table->uuid('transfer_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'warehouse_id', 'id']);
            $table->index(['product_id', 'warehouse_id']);
            $table->index('transfer_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_levels ADD CONSTRAINT stock_levels_not_negative CHECK (quantity >= 0)');
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_not_zero CHECK (quantity <> 0)');
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_balance_not_negative CHECK (balance_after >= 0)');

            // The model already refuses updates and deletes; this covers raw SQL and any other client.
            // OR REPLACE: `migrate:fresh` drops tables but not functions.
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION stock_movements_are_immutable() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'stock_movements is append-only: % is not allowed', TG_OP;
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER stock_movements_immutable
                    BEFORE UPDATE OR DELETE ON stock_movements
                    FOR EACH ROW EXECUTE FUNCTION stock_movements_are_immutable();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('warehouses');

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS stock_movements_are_immutable()');
        }
    }
};
