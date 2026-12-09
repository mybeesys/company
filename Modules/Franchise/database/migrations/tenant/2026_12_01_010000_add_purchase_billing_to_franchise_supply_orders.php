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
            if (! Schema::hasColumn('franchise_supply_orders', 'billing_purchase_document_type')) {
                $table->string('billing_purchase_document_type', 64)->nullable()->after('billing_document_id');
            }
            if (! Schema::hasColumn('franchise_supply_orders', 'billing_purchase_document_id')) {
                $table->unsignedBigInteger('billing_purchase_document_id')->nullable()->after('billing_purchase_document_type');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('franchise_supply_orders')) {
            return;
        }

        Schema::table('franchise_supply_orders', function (Blueprint $table) {
            if (Schema::hasColumn('franchise_supply_orders', 'billing_purchase_document_id')) {
                $table->dropColumn('billing_purchase_document_id');
            }
            if (Schema::hasColumn('franchise_supply_orders', 'billing_purchase_document_type')) {
                $table->dropColumn('billing_purchase_document_type');
            }
        });
    }
};
