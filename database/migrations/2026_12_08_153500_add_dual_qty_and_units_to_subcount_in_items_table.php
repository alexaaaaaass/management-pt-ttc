<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subcount_in_items')) {
            return;
        }

        Schema::table('subcount_in_items', function (Blueprint $table) {
            if (! Schema::hasColumn('subcount_in_items', 'qty_asal_dipakai')) {
                $table->decimal('qty_asal_dipakai', 15, 2)->nullable()->after('qty_dikirim');
            }
            if (! Schema::hasColumn('subcount_in_items', 'satuan_asal_id')) {
                $table->foreignId('satuan_asal_id')->nullable()->after('qty_asal_dipakai')->constrained('master_satuans')->nullOnDelete();
            }
            if (! Schema::hasColumn('subcount_in_items', 'qty_waste')) {
                $table->decimal('qty_waste', 15, 2)->default(0)->after('qty_diterima');
            }
            if (! Schema::hasColumn('subcount_in_items', 'satuan_hasil_id')) {
                $table->foreignId('satuan_hasil_id')->nullable()->after('qty_waste')->constrained('master_satuans')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('subcount_in_items')) {
            return;
        }

        Schema::table('subcount_in_items', function (Blueprint $table) {
            if (Schema::hasColumn('subcount_in_items', 'satuan_hasil_id')) {
                $table->dropConstrainedForeignId('satuan_hasil_id');
            }
            if (Schema::hasColumn('subcount_in_items', 'qty_waste')) {
                $table->dropColumn('qty_waste');
            }
            if (Schema::hasColumn('subcount_in_items', 'satuan_asal_id')) {
                $table->dropConstrainedForeignId('satuan_asal_id');
            }
            if (Schema::hasColumn('subcount_in_items', 'qty_asal_dipakai')) {
                $table->dropColumn('qty_asal_dipakai');
            }
        });
    }
};
