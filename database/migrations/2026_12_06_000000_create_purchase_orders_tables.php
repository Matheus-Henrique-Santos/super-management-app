<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // Sequential per company, shown as "PC-000042".
            $table->unsignedInteger('number');
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            // Where the goods are delivered and received into stock.
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('draft');
            $table->date('expected_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
            $table->index('supplier_id');
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            // Agreed cost, copied from the supplier terms when the order is created.
            $table->bigInteger('unit_cost_cents');
            $table->unsignedInteger('received_quantity')->default(0);
            $table->timestamps();

            $table->unique(['purchase_order_id', 'product_id']);
            $table->index('product_id');
        });

        // One row per delivery registered. The idempotency key makes a retried
        // or double-submitted receipt a no-op instead of a second stock entry.
        Schema::create('purchase_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('idempotency_key');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['purchase_order_id', 'idempotency_key']);
        });

        // Which order line each receipt covered, and the stock movement it produced.
        Schema::create('purchase_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_movement_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');

            $table->unique(['purchase_receipt_id', 'purchase_order_item_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT purchase_order_items_quantity_positive CHECK (quantity > 0)');
            DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT purchase_order_items_cost_not_negative CHECK (unit_cost_cents >= 0)');
            DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT purchase_order_items_received_within_ordered CHECK (received_quantity BETWEEN 0 AND quantity)');
            DB::statement('ALTER TABLE purchase_receipt_items ADD CONSTRAINT purchase_receipt_items_quantity_positive CHECK (quantity > 0)');
            DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_status_known CHECK (status IN ('draft', 'submitted', 'partially_received', 'received', 'cancelled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipt_items');
        Schema::dropIfExists('purchase_receipts');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
