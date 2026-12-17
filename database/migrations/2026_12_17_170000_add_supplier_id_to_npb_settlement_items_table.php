<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('npb_settlement_items') && ! Schema::hasColumn('npb_settlement_items', 'supplier_id')) {
            Schema::table('npb_settlement_items', function (Blueprint $table) {
                $table->foreignId('supplier_id')
                    ->nullable()
                    ->after('coa_sumber_id')
                    ->constrained('master_suppliers')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('npb_settlement_items') && Schema::hasColumn('npb_settlement_items', 'supplier_id')) {
            Schema::table('npb_settlement_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('supplier_id');
            });
        }
    }
};
