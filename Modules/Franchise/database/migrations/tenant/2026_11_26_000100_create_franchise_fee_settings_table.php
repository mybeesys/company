<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('franchise_fee_settings')) {
            Schema::create('franchise_fee_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('franchise_company_id')->nullable()->unique();
                /** net_before_tax_after_discounts_returns (safe default) */
                $table->string('sales_basis', 64)->default('net_before_tax_after_discounts_returns');
                $table->string('fee_posting_mode', 64)->default('draft_pending_review');
                $table->boolean('exclude_shipping')->default(true);
                $table->boolean('exclude_tips')->default(true);
                $table->boolean('exclude_cancelled')->default(true);
                $table->boolean('exclude_service_fees')->default(true);
                $table->boolean('exclude_internal_consumption')->default(true);
                $table->json('excluded_channels')->nullable();
                $table->json('excluded_product_ids')->nullable();
                $table->unsignedBigInteger('grantor_royalty_income_account_id')->nullable();
                $table->unsignedBigInteger('grantor_marketing_fund_account_id')->nullable();
                $table->unsignedBigInteger('franchisee_royalty_expense_account_id')->nullable();
                $table->unsignedBigInteger('franchisee_marketing_expense_account_id')->nullable();
                $table->timestamps();

                $table->foreign('franchise_company_id', 'franchise_fee_settings_company_fk')
                    ->references('id')->on('franchise_companies')->nullOnDelete();
            });
        }

        if (! DB::table('franchise_fee_settings')->whereNull('franchise_company_id')->exists()) {
            DB::table('franchise_fee_settings')->insert([
                'franchise_company_id' => null,
                'sales_basis' => 'net_before_tax_after_discounts_returns',
                'fee_posting_mode' => 'draft_pending_review',
                'exclude_shipping' => true,
                'exclude_tips' => true,
                'exclude_cancelled' => true,
                'exclude_service_fees' => true,
                'exclude_internal_consumption' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_fee_settings');
    }
};
