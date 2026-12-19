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
            if (! Schema::hasColumn('franchise_supply_orders', 'invoice_type')) {
                $table->string('invoice_type', 16)->nullable()->after('billing_status');
            }
            if (! Schema::hasColumn('franchise_supply_orders', 'grantor_collection_account_id')) {
                $table->unsignedBigInteger('grantor_collection_account_id')->nullable()->after('invoice_type');
            }
            if (! Schema::hasColumn('franchise_supply_orders', 'franchisee_purchase_account_id')) {
                $table->unsignedBigInteger('franchisee_purchase_account_id')->nullable()->after('grantor_collection_account_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('franchise_supply_orders')) {
            return;
        }

        Schema::table('franchise_supply_orders', function (Blueprint $table) {
            if (Schema::hasColumn('franchise_supply_orders', 'franchisee_purchase_account_id')) {
                $table->dropColumn('franchisee_purchase_account_id');
            }
            if (Schema::hasColumn('franchise_supply_orders', 'grantor_collection_account_id')) {
                $table->dropColumn('grantor_collection_account_id');
            }
            if (Schema::hasColumn('franchise_supply_orders', 'invoice_type')) {
                $table->dropColumn('invoice_type');
            }
        });
    }
};
