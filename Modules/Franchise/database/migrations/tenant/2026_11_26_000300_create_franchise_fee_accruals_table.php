<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_fee_accruals')) {
            return;
        }

        Schema::create('franchise_fee_accruals', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 64)->unique();
            $table->foreignId('franchise_company_id')->constrained('franchise_companies')->cascadeOnDelete();
            $table->unsignedBigInteger('contract_id')->nullable()->index();
            $table->unsignedBigInteger('fee_rule_id')->nullable()->index();
            $table->string('fee_type', 32)->index(); // royalty | marketing
            /** 0 = franchisee aggregate scope */
            $table->unsignedBigInteger('establishment_id')->default(0)->index();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 32)->default('calculated')->index();
            $table->decimal('sales_basis_amount', 18, 4)->default(0);
            $table->decimal('fee_amount', 18, 4)->default(0);
            $table->decimal('adjustment_total', 18, 4)->default(0);
            $table->decimal('net_amount', 18, 4)->default(0);
            $table->json('rule_snapshot')->nullable();
            $table->json('sales_summary')->nullable();
            $table->string('billing_status', 32)->default('none');
            $table->string('billing_document_type', 64)->nullable();
            $table->unsignedBigInteger('billing_document_id')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->unsignedBigInteger('calculated_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('invoiced_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->text('cancel_reason')->nullable();
            /** Set for active accruals; cleared on cancel so the period can be recalculated */
            $table->string('dedupe_key', 191)->nullable()->unique();
            $table->timestamps();

            $table->index(
                ['franchise_company_id', 'fee_type', 'establishment_id', 'period_start', 'period_end'],
                'franchise_fee_accruals_period_idx'
            );
            $table->foreign('fee_rule_id', 'franchise_fee_accruals_rule_fk')
                ->references('id')->on('franchise_fee_rules')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_fee_accruals');
    }
};
