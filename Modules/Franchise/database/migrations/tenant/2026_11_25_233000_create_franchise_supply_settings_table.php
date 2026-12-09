<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('franchise_supply_settings')) {
            Schema::create('franchise_supply_settings', function (Blueprint $table) {
                $table->id();
                /** null = tenant-wide system defaults */
                $table->unsignedBigInteger('franchise_company_id')->nullable()->unique();
                $table->string('supply_billing_trigger', 64)->default('on_receipt_or_approval_draft');
                $table->boolean('supply_allow_direct_approval_adjustment')->default(true);
                $table->boolean('supply_auto_close_discrepancy')->default(false);
                $table->boolean('supply_copy_supplier_cost')->default(false);
                $table->timestamps();

                $table->foreign('franchise_company_id', 'franchise_supply_settings_company_fk')
                    ->references('id')
                    ->on('franchise_companies')
                    ->nullOnDelete();
            });
        }

        $exists = DB::table('franchise_supply_settings')->whereNull('franchise_company_id')->exists();
        if (! $exists) {
            DB::table('franchise_supply_settings')->insert([
                'franchise_company_id' => null,
                'supply_billing_trigger' => 'on_receipt_or_approval_draft',
                'supply_allow_direct_approval_adjustment' => true,
                'supply_auto_close_discrepancy' => false,
                'supply_copy_supplier_cost' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_supply_settings');
    }
};
