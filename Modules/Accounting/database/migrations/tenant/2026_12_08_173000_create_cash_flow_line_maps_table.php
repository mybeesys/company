<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cash_flow_line_maps')) {
            return;
        }

        Schema::create('cash_flow_line_maps', function (Blueprint $table) {
            $table->id();
            $table->string('line_key', 80)->unique();
            $table->json('account_ids');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_flow_line_maps');
    }
};
