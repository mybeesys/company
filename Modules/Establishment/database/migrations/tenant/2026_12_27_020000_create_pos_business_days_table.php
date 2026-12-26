<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pos_business_days')) {
            Schema::create('pos_business_days', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('establishment_id');
                $table->date('business_date');
                $table->timestamp('opened_at');
                $table->timestamp('closed_at')->nullable();
                $table->unsignedBigInteger('opened_by')->nullable();
                $table->unsignedBigInteger('closed_by')->nullable();
                $table->string('status', 20)->default('open');
                $table->string('notes', 500)->nullable();
                $table->timestamps();
                $table->unique(['establishment_id', 'business_date'], 'pos_business_days_branch_date_unique');
                $table->index(['establishment_id', 'status']);
            });
        }

        if (Schema::hasTable('cash_registers') && ! Schema::hasColumn('cash_registers', 'business_date')) {
            Schema::table('cash_registers', function (Blueprint $table) {
                $table->date('business_date')->nullable()->after('shift_number');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cash_registers') && Schema::hasColumn('cash_registers', 'business_date')) {
            Schema::table('cash_registers', function (Blueprint $table) {
                $table->dropColumn('business_date');
            });
        }

        Schema::dropIfExists('pos_business_days');
    }
};
