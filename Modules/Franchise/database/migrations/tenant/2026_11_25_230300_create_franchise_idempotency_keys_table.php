<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('franchise_idempotency_keys')) {
            return;
        }

        Schema::create('franchise_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key', 191);
            $table->string('scope', 128);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->json('response_body')->nullable();
            $table->unsignedBigInteger('franchise_id')->nullable()->index();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('status', 32)->default('processing')->index(); // processing|completed|failed
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['key', 'scope'], 'franchise_idempotency_key_scope_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_idempotency_keys');
    }
};
