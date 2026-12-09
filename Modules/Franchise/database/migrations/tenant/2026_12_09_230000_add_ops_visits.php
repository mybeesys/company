<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_visits') && ! Schema::hasColumn('franchise_visits', 'kind')) {
            Schema::table('franchise_visits', function (Blueprint $table) {
                $table->string('kind', 24)->default('evaluation')->after('status')->index();
            });
        }

        if (! Schema::hasTable('franchise_ops_assignees')) {
            Schema::create('franchise_ops_assignees', function (Blueprint $table) {
                $table->id();
                $table->foreignId('franchise_company_id')->unique()->constrained('franchise_companies')->cascadeOnDelete();
                $table->unsignedBigInteger('employee_id')->index();
                $table->unsignedBigInteger('assigned_by')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_ops_assignees');
        if (Schema::hasTable('franchise_visits') && Schema::hasColumn('franchise_visits', 'kind')) {
            Schema::table('franchise_visits', function (Blueprint $table) {
                $table->dropIndex(['kind']);
                $table->dropColumn('kind');
            });
        }
    }
};
