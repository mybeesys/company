<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('franchise_visit_custom_lists')) {
            return;
        }
        if (! Schema::hasColumn('franchise_visit_custom_lists', 'host_list_id')) {
            Schema::table('franchise_visit_custom_lists', function (Blueprint $table) {
                $table->string('host_list_id', 40)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('franchise_visit_custom_lists') && Schema::hasColumn('franchise_visit_custom_lists', 'host_list_id')) {
            Schema::table('franchise_visit_custom_lists', function (Blueprint $table) {
                $table->dropUnique(['host_list_id']);
                $table->dropColumn('host_list_id');
            });
        }
    }
};
