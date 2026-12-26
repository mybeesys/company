<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cashier_order_sequences')) {
            Schema::create('cashier_order_sequences', function (Blueprint $table) {
                $table->id();
                $table->string('scope_key', 40);
                $table->string('allocation_key', 40);
                $table->string('period_key', 40);
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();
                $table->unique(['scope_key', 'allocation_key', 'period_key'], 'cashier_order_sequences_unique');
            });
        }

        if (! Schema::hasTable('cashier_order_recycled')) {
            Schema::create('cashier_order_recycled', function (Blueprint $table) {
                $table->id();
                $table->string('scope_key', 40);
                $table->string('allocation_key', 40);
                $table->string('period_key', 40);
                $table->unsignedInteger('seq');
                $table->timestamps();
                $table->unique(['scope_key', 'allocation_key', 'period_key', 'seq'], 'cashier_order_recycled_unique');
            });
        }

        foreach (['transactions', 'table_orders'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'cashier_order_seq')) {
                    $table->unsignedInteger('cashier_order_seq')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'cashier_display_no')) {
                    $table->string('cashier_display_no', 40)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'cashier_system_no')) {
                    $table->string('cashier_system_no', 40)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'cashier_kitchen_no')) {
                    $table->string('cashier_kitchen_no', 40)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'cashier_order_period')) {
                    $table->string('cashier_order_period', 40)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'cashier_order_reused')) {
                    $table->boolean('cashier_order_reused')->default(false);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['transactions', 'table_orders'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                foreach ([
                    'cashier_order_seq',
                    'cashier_display_no',
                    'cashier_system_no',
                    'cashier_kitchen_no',
                    'cashier_order_period',
                    'cashier_order_reused',
                ] as $column) {
                    if (Schema::hasColumn($tableName, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        Schema::dropIfExists('cashier_order_recycled');
        Schema::dropIfExists('cashier_order_sequences');
    }
};
