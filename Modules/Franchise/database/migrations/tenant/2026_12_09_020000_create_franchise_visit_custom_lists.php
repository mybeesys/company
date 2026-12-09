<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('franchise_visit_custom_lists')) {
            Schema::create('franchise_visit_custom_lists', function (Blueprint $table) {
                $table->id();
                $table->string('title_ar', 240);
                $table->string('title_en', 240);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('franchise_visit_custom_items')) {
            Schema::create('franchise_visit_custom_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('list_id')->constrained('franchise_visit_custom_lists')->cascadeOnDelete();
                $table->string('label_ar', 500);
                $table->string('label_en', 500);
                $table->boolean('is_critical')->default(false);
                $table->boolean('requires_note')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_visit_custom_items');
        Schema::dropIfExists('franchise_visit_custom_lists');
    }
};
