<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Own franchisee-created categories/subcategories so they do not leak into HQ catalog
 * and remain visible to the creating franchisee even before products are attached.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_categories') && ! Schema::hasColumn('product_categories', 'franchise_id')) {
            Schema::table('product_categories', function (Blueprint $table) {
                $table->unsignedBigInteger('franchise_id')->nullable()->after('active')->index();
            });
        }

        if (Schema::hasTable('product_subcategories') && ! Schema::hasColumn('product_subcategories', 'franchise_id')) {
            Schema::table('product_subcategories', function (Blueprint $table) {
                $table->unsignedBigInteger('franchise_id')->nullable()->after('active')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_categories') && Schema::hasColumn('product_categories', 'franchise_id')) {
            Schema::table('product_categories', function (Blueprint $table) {
                $table->dropColumn('franchise_id');
            });
        }

        if (Schema::hasTable('product_subcategories') && Schema::hasColumn('product_subcategories', 'franchise_id')) {
            Schema::table('product_subcategories', function (Blueprint $table) {
                $table->dropColumn('franchise_id');
            });
        }
    }
};
