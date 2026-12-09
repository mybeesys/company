<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'product_attributes',
            'product_attributeclass',
            'product_modifierclasses',
            'product_custom_menus',
        ] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'franchise_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->unsignedBigInteger('franchise_id')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ([
            'product_attributes',
            'product_attributeclass',
            'product_modifierclasses',
            'product_custom_menus',
        ] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'franchise_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('franchise_id');
                });
            }
        }
    }
};
