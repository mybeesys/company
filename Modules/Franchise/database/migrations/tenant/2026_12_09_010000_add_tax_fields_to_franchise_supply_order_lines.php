<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('franchise_supply_order_lines')) {
            return;
        }

        Schema::table('franchise_supply_order_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('franchise_supply_order_lines', 'tax_rate')) {
                $table->decimal('tax_rate', 8, 4)->nullable()->after('unit_cost');
            }
            if (! Schema::hasColumn('franchise_supply_order_lines', 'tax_inclusive')) {
                $table->boolean('tax_inclusive')->default(false)->after('tax_rate');
            }
            if (! Schema::hasColumn('franchise_supply_order_lines', 'vat_value')) {
                $table->decimal('vat_value', 18, 4)->default(0)->after('tax_inclusive');
            }
            if (! Schema::hasColumn('franchise_supply_order_lines', 'total_before_vat')) {
                $table->decimal('total_before_vat', 18, 4)->default(0)->after('vat_value');
            }
            if (! Schema::hasColumn('franchise_supply_order_lines', 'total_after_vat')) {
                $table->decimal('total_after_vat', 18, 4)->default(0)->after('total_before_vat');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('franchise_supply_order_lines')) {
            return;
        }

        Schema::table('franchise_supply_order_lines', function (Blueprint $table) {
            foreach (['tax_rate', 'tax_inclusive', 'vat_value', 'total_before_vat', 'total_after_vat'] as $column) {
                if (Schema::hasColumn('franchise_supply_order_lines', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
