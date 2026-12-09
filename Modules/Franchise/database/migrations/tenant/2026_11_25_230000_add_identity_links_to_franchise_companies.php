<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('franchise_companies', function (Blueprint $table) {
            if (! Schema::hasColumn('franchise_companies', 'customer_contact_id')) {
                $table->unsignedBigInteger('customer_contact_id')->nullable();
            }
            if (! Schema::hasColumn('franchise_companies', 'supplier_contact_id')) {
                $table->unsignedBigInteger('supplier_contact_id')->nullable();
            }
        });

        // Soft FKs: cs_contacts may already hold historical rows; nullOnDelete keeps franchise companies intact.
        if (Schema::hasTable('cs_contacts')) {
            Schema::table('franchise_companies', function (Blueprint $table) {
                $customerFk = 'franchise_companies_customer_contact_id_foreign';
                $supplierFk = 'franchise_companies_supplier_contact_id_foreign';

                if (! $this->constraintExists($customerFk) && Schema::hasColumn('franchise_companies', 'customer_contact_id')) {
                    $table->foreign('customer_contact_id', $customerFk)
                        ->references('id')
                        ->on('cs_contacts')
                        ->nullOnDelete();
                }

                if (! $this->constraintExists($supplierFk) && Schema::hasColumn('franchise_companies', 'supplier_contact_id')) {
                    $table->foreign('supplier_contact_id', $supplierFk)
                        ->references('id')
                        ->on('cs_contacts')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('franchise_companies', function (Blueprint $table) {
            if (Schema::hasColumn('franchise_companies', 'customer_contact_id')) {
                try {
                    $table->dropForeign(['customer_contact_id']);
                } catch (\Throwable) {
                    // ignore if FK was never created
                }
                $table->dropColumn('customer_contact_id');
            }
            if (Schema::hasColumn('franchise_companies', 'supplier_contact_id')) {
                try {
                    $table->dropForeign(['supplier_contact_id']);
                } catch (\Throwable) {
                    // ignore if FK was never created
                }
                $table->dropColumn('supplier_contact_id');
            }
        });
    }

    private function constraintExists(string $name): bool
    {
        $found = \Illuminate\Support\Facades\DB::selectOne(
            'select CONSTRAINT_NAME from information_schema.TABLE_CONSTRAINTS
             where TABLE_SCHEMA = database() and TABLE_NAME = ? and CONSTRAINT_NAME = ? limit 1',
            ['franchise_companies', $name]
        );

        return $found !== null;
    }
};
