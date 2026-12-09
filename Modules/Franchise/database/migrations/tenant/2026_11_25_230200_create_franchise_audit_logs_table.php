<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_audit_logs')) {
            return;
        }

        Schema::create('franchise_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 128)->index();
            $table->unsignedBigInteger('entity_id')->nullable()->index();
            $table->unsignedBigInteger('franchise_id')->nullable()->index();
            $table->unsignedBigInteger('contract_id')->nullable()->index();
            $table->unsignedBigInteger('establishment_id')->nullable()->index();
            $table->string('event', 64)->index();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->timestamp('effective_at')->nullable()->index();
            $table->string('idempotency_key', 191)->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['entity_type', 'entity_id', 'created_at'], 'franchise_audit_entity_time_idx');
            $table->index(['franchise_id', 'created_at'], 'franchise_audit_franchise_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_audit_logs');
    }
};
