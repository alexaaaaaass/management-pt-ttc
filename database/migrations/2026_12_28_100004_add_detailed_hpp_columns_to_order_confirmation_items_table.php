<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_confirmation_items')) {
            return;
        }

        Schema::table('order_confirmation_items', function (Blueprint $table) {
            if (! Schema::hasColumn('order_confirmation_items', 'biaya_bom_pendukung')) {
                $table->decimal('biaya_bom_pendukung', 15, 2)->default(0)->after('biaya_bahan');
            }
            if (! Schema::hasColumn('order_confirmation_items', 'biaya_mesin')) {
                $table->decimal('biaya_mesin', 15, 2)->default(0)->after('biaya_proses');
            }
            if (! Schema::hasColumn('order_confirmation_items', 'biaya_penyusutan')) {
                $table->decimal('biaya_penyusutan', 15, 2)->default(0)->after('biaya_mesin');
            }
            if (! Schema::hasColumn('order_confirmation_items', 'biaya_overhead')) {
                $table->decimal('biaya_overhead', 15, 2)->default(0)->after('biaya_penyusutan');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('order_confirmation_items')) {
            return;
        }

        Schema::table('order_confirmation_items', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['biaya_bom_pendukung', 'biaya_mesin', 'biaya_penyusutan', 'biaya_overhead'],
                fn (string $col) => Schema::hasColumn('order_confirmation_items', $col)
            ));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
