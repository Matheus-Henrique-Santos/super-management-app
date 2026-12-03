<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('trade_name', 150)->nullable();
            // Normalized: 14 characters, numeric or alphanumeric (new format from July 2026).
            $table->char('cnpj', 14);
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('city', 100)->nullable();
            $table->char('state', 2)->nullable();
            $table->timestamps();
            $table->softDeletes();

            // The same supplier can serve many companies, but only once per company.
            // Trashed rows keep their CNPJ: re-registering means restoring the old record.
            $table->unique(['tenant_id', 'cnpj']);
            $table->index(['tenant_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
