<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // Normalized: upper case, letters, digits, dot, dash and underscore.
            $table->string('sku', 40);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('unit', 3);
            // Money as integer cents (the legacy schema used float for preco_venda).
            $table->bigInteger('price_cents');
            // Quantities in whole units of `unit`; the reorder feature reads min/max.
            $table->unsignedInteger('min_stock')->default(0);
            $table->unsignedInteger('max_stock')->nullable();
            // Dimensions live on the product (the legacy produto_detalhes table is gone).
            $table->unsignedInteger('length_mm')->nullable();
            $table->unsignedInteger('width_mm')->nullable();
            $table->unsignedInteger('height_mm')->nullable();
            $table->unsignedInteger('weight_g')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Trashed rows keep their SKU: re-registering means restoring the old record.
            $table->unique(['tenant_id', 'sku']);
            $table->index(['tenant_id', 'name']);
        });

        Schema::create('product_supplier', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->bigInteger('cost_cents');
            $table->unsignedSmallInteger('lead_time_days');
            $table->string('supplier_sku', 60)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'supplier_id']);
            $table->index('supplier_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            // Invariants the application already validates, enforced where no code path can skip them.
            DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_not_negative CHECK (price_cents >= 0)');
            DB::statement('ALTER TABLE products ADD CONSTRAINT products_min_not_above_max CHECK (max_stock IS NULL OR min_stock <= max_stock)');
            DB::statement('ALTER TABLE product_supplier ADD CONSTRAINT product_supplier_cost_not_negative CHECK (cost_cents >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_supplier');
        Schema::dropIfExists('products');
    }
};
