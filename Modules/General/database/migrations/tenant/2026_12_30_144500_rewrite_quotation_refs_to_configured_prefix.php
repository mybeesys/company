<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transactions') || ! Schema::hasTable('prefix_settings')) {
            return;
        }

        $prefix = trim((string) (DB::table('prefix_settings')->where('type', 'quotations')->value('prefix') ?: 'QTN'));
        if ($prefix === '') {
            $prefix = 'QTN';
        }

        $rows = DB::table('transactions')
            ->where('type', 'quotation')
            ->orderBy('id')
            ->get(['id', 'ref_no']);

        foreach ($rows as $row) {
            $ref = trim((string) $row->ref_no);
            if (! preg_match('/^(.+)-(\d{4}\/\d+)$/', $ref, $matches)) {
                continue;
            }

            $currentPrefix = $matches[1];
            if ($currentPrefix === $prefix) {
                continue;
            }

            // Quotations were generated with the invoice fallback, not the quotations prefix.
            if (! in_array($currentPrefix, ['INV00', 'INV'], true)) {
                continue;
            }

            $newRef = $prefix.'-'.$matches[2];
            $collision = DB::table('transactions')
                ->where('ref_no', $newRef)
                ->where('id', '!=', $row->id)
                ->exists();

            if ($collision) {
                continue;
            }

            DB::table('transactions')->where('id', $row->id)->update(['ref_no' => $newRef]);
        }
    }

    public function down(): void
    {
        // Historical quotation numbers are not restored automatically.
    }
};
