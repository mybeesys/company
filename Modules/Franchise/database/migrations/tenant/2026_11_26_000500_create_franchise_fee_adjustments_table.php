<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_fee_adjustments')) {
            return;
        }

        Schema::create('franchise_fee_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accrual_id')->constrained('franchise_fee_accruals')->cascadeOnDelete();
            $table->string('adjustment_type', 32); // adjustment | credit_note | debit_note
            $table->decimal('amount', 18, 4); // credit_note typically negative (reduces amount owed)
            $table->text('reason');
            $table->string('status', 32)->default('approved'); // pending | approved | cancelled
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['accrual_id', 'status'], 'franchise_fee_adjustments_accrual_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_fee_adjustments');
    }
};
