<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Explicit reference links for franchise identity and (P2-ready) catalog mapping.
 * Prefer IDs over name/code matching when resolving entities across grantor/grantee context.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_reference_links')) {
            return;
        }

        Schema::create('franchise_reference_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('franchise_id')->constrained('franchise_companies')->cascadeOnDelete();
            /** @see Modules\Franchise\Support\FranchiseReferenceTypes */
            $table->string('link_type', 64)->index();
            $table->string('source_type', 64);
            $table->unsignedBigInteger('source_id');
            $table->string('target_type', 64)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(
                ['franchise_id', 'link_type', 'source_type', 'source_id'],
                'franchise_ref_links_unique_source'
            );
            $table->index(['link_type', 'source_type', 'source_id'], 'franchise_ref_links_source_idx');
            $table->index(['link_type', 'target_type', 'target_id'], 'franchise_ref_links_target_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_reference_links');
    }
};
