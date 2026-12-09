<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_supply_order_lines')) {
            return;
        }

        Schema::create('franchise_supply_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')
                ->constrained('franchise_supply_orders')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('reference_link_id')->nullable();
            $table->string('product_name_snapshot', 255)->nullable();
            $table->string('unit_name_snapshot', 128)->nullable();
            $table->decimal('requested_qty', 18, 4)->default(0);
            $table->decimal('approved_qty', 18, 4)->nullable();
            $table->decimal('shipped_qty', 18, 4)->default(0);
            $table->decimal('received_qty', 18, 4)->default(0);
            $table->decimal('discrepancy_qty', 18, 4)->default(0);
            $table->string('approval_adjustment_reason', 500)->nullable();
            $table->boolean('receive_overage_exception')->default(false);
            $table->string('receive_overage_reason', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->decimal('unit_cost', 18, 4)->nullable();
            $table->timestamps();

            $table->index(['supply_order_id', 'product_id'], 'franchise_supply_lines_order_product_idx');
            $table->foreign('product_id', 'franchise_supply_lines_product_fk')
                ->references('id')
                ->on('product_products')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_supply_order_lines');
    }
};
