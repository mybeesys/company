<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('franchise_supply_orders')) {
            return;
        }

        Schema::table('franchise_supply_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('franchise_supply_orders', 'franchisee_cash_account_id')) {
                $table->unsignedBigInteger('franchisee_cash_account_id')->nullable();
            }
            if (! Schema::hasColumn('franchise_supply_orders', 'franchisee_due_account_id')) {
                $table->unsignedBigInteger('franchisee_due_account_id')->nullable();
            }
            if (! Schema::hasColumn('franchise_supply_orders', 'grantor_paid_amount')) {
                $table->decimal('grantor_paid_amount', 22, 4)->nullable();
            }
            if (! Schema::hasColumn('franchise_supply_orders', 'grantor_paid_on')) {
                $table->timestamp('grantor_paid_on')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('franchise_supply_orders')) {
            return;
        }

        Schema::table('franchise_supply_orders', function (Blueprint $table) {
            foreach (['franchisee_cash_account_id', 'franchisee_due_account_id', 'grantor_paid_amount', 'grantor_paid_on'] as $col) {
                if (Schema::hasColumn('franchise_supply_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
