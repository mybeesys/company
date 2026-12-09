<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('franchise_visits')) {
            Schema::create('franchise_visits', function (Blueprint $table) {
                $table->id();
                $table->string('reference_no', 64)->unique();
                $table->foreignId('franchise_company_id')->constrained('franchise_companies')->cascadeOnDelete();
                $table->unsignedBigInteger('establishment_id')->index();
                $table->unsignedBigInteger('supervisor_id')->nullable()->index();
                $table->string('template_code', 64)->index();
                $table->unsignedInteger('template_version')->default(1);
                $table->json('template_snapshot');
                $table->string('status', 32)->default('draft')->index();
                $table->timestamp('visited_at')->nullable();
                $table->json('summary')->nullable();
                $table->text('supervisor_notes')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->unsignedBigInteger('submitted_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedBigInteger('cancelled_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('franchise_visit_results')) {
            Schema::create('franchise_visit_results', function (Blueprint $table) {
                $table->id();
                $table->foreignId('visit_id')->constrained('franchise_visits')->cascadeOnDelete();
                $table->string('item_key', 80)->index();
                $table->string('group_id', 40);
                $table->string('list_id', 40);
                $table->string('label_ar', 500);
                $table->string('label_en', 500);
                $table->boolean('is_critical')->default(false);
                $table->boolean('requires_note')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('result', 24)->nullable()->index();
                $table->text('notes')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->unique(['visit_id', 'item_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_visit_results');
        Schema::dropIfExists('franchise_visits');
    }
};
