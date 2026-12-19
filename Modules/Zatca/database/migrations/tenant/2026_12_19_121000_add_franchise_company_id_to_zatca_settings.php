<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('zatca_settings')) {
            return;
        }

        if (Schema::hasColumn('zatca_settings', 'franchise_company_id')) {
            return;
        }

        Schema::table('zatca_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('franchise_company_id')->nullable()->after('id');
            $table->unique('franchise_company_id', 'zatca_settings_franchise_company_id_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('zatca_settings') || ! Schema::hasColumn('zatca_settings', 'franchise_company_id')) {
            return;
        }

        Schema::table('zatca_settings', function (Blueprint $table) {
            $table->dropUnique('zatca_settings_franchise_company_id_unique');
            $table->dropColumn('franchise_company_id');
        });
    }
};
