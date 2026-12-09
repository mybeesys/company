<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Royalty & Marketing fee rules — independent of franchise_contracts.reality_fees (kept for BC).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_fee_rules')) {
            return;
        }

        Schema::create('franchise_fee_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('franchise_company_id')->constrained('franchise_companies')->cascadeOnDelete();
            $table->unsignedBigInteger('contract_id')->nullable()->index();
            $table->string('fee_type', 32)->index(); // royalty | marketing
            $table->string('calc_method', 64); // percentage | fixed | percentage_with_minimum | tiered
            $table->decimal('percentage', 10, 4)->nullable();
            $table->decimal('fixed_amount', 18, 4)->nullable();
            $table->decimal('minimum_amount', 18, 4)->nullable();
            $table->json('tiers')->nullable(); // [{min, max, rate}]
            $table->string('scope', 32)->default('per_establishment'); // per_establishment | franchisee_aggregate
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->date('waiver_from')->nullable();
            $table->date('waiver_to')->nullable();
            $table->decimal('waiver_percent', 8, 4)->nullable(); // 100 = full waiver
            $table->date('temporary_discount_from')->nullable();
            $table->date('temporary_discount_to')->nullable();
            $table->decimal('temporary_discount_percent', 8, 4)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->json('sales_basis_overrides')->nullable();
            $table->unsignedBigInteger('grantor_account_id')->nullable();
            $table->unsignedBigInteger('franchisee_account_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['franchise_company_id', 'fee_type', 'is_active'], 'franchise_fee_rules_company_type_idx');
            $table->foreign('contract_id', 'franchise_fee_rules_contract_fk')
                ->references('id')->on('franchise_contracts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_fee_rules');
    }
};
