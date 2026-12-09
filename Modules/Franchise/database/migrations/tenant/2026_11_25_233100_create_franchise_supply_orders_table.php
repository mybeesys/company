<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_supply_orders')) {
            return;
        }

        Schema::create('franchise_supply_orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 64)->unique();
            $table->foreignId('franchise_company_id')->constrained('franchise_companies')->cascadeOnDelete();
            $table->unsignedBigInteger('establishment_id');
            $table->unsignedBigInteger('customer_contact_id')->nullable();
            $table->unsignedBigInteger('supplier_contact_id')->nullable();
            $table->string('status', 32)->default('draft')->index();
            $table->text('notes')->nullable();
            $table->string('ship_reference', 128)->nullable();
            $table->text('ship_notes')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->unsignedBigInteger('shipped_by')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            /** Explicit link to an existing inventory doc — never auto-double-deduct */
            $table->string('grantor_stock_ref_type', 64)->nullable();
            $table->unsignedBigInteger('grantor_stock_ref_id')->nullable();
            $table->timestamp('grantor_stock_linked_at')->nullable();
            $table->string('billing_status', 32)->default('none')->index();
            $table->string('billing_document_type', 64)->nullable();
            $table->unsignedBigInteger('billing_document_id')->nullable();
            $table->json('discrepancy_summary')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['franchise_company_id', 'status'], 'franchise_supply_orders_company_status_idx');
            $table->index(['establishment_id', 'status'], 'franchise_supply_orders_est_status_idx');
            $table->foreign('establishment_id', 'franchise_supply_orders_est_fk')
                ->references('id')
                ->on('est_establishments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_supply_orders');
    }
};
