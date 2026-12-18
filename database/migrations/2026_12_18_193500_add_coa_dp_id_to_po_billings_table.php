<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('po_billings') && ! Schema::hasColumn('po_billings', 'coa_dp_id')) {
            Schema::table('po_billings', function (Blueprint $table) {
                $table->foreignId('coa_dp_id')
                    ->nullable()
                    ->after('coa_beban_id')
                    ->constrained('master_coas')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('po_billings') && Schema::hasColumn('po_billings', 'coa_dp_id')) {
            Schema::table('po_billings', function (Blueprint $table) {
                $table->dropConstrainedForeignId('coa_dp_id');
            });
        }
    }
};
