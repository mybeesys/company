<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_fee_accrual_sales')) {
            return;
        }

        Schema::create('franchise_fee_accrual_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accrual_id')->constrained('franchise_fee_accruals')->cascadeOnDelete();
            $table->unsignedBigInteger('transaction_id')->nullable()->index();
            $table->unsignedBigInteger('establishment_id')->nullable()->index();
            $table->date('transaction_date')->nullable();
            $table->string('transaction_type', 32)->nullable();
            $table->string('ref_no', 128)->nullable();
            $table->string('inclusion', 16)->default('included'); // included | excluded
            $table->string('exclusion_reason', 255)->nullable();
            $table->decimal('amount_before_tax', 18, 4)->default(0);
            $table->decimal('amount_contribution', 18, 4)->default(0);
            $table->timestamps();

            $table->index(['accrual_id', 'inclusion'], 'franchise_fee_sales_accrual_inclusion_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_fee_accrual_sales');
    }
};
