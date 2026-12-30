<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('finish_good_item_materials')) {
            return;
        }

        // Pastikan baris legacy yang masih NULL diubah ke 0 sebelum kolom diubah menjadi NOT NULL
        DB::table('finish_good_item_materials')
            ->whereNull('qty')
            ->update(['qty' => 0]);

        Schema::table('finish_good_item_materials', function (Blueprint $table) {
            $table->decimal('qty', 18, 6)->default(0)->nullable(false)->change();

            if (! Schema::hasColumn('finish_good_item_materials', 'basis_qty')) {
                $table->unsignedInteger('basis_qty')->default(1)->after('qty');
            }

            if (! Schema::hasColumn('finish_good_item_materials', 'is_kertas_utama')) {
                $table->boolean('is_kertas_utama')->default(false)->after('waste');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('finish_good_item_materials')) {
            return;
        }

        Schema::table('finish_good_item_materials', function (Blueprint $table) {
            if (Schema::hasColumn('finish_good_item_materials', 'is_kertas_utama')) {
                $table->dropColumn('is_kertas_utama');
            }

            if (Schema::hasColumn('finish_good_item_materials', 'basis_qty')) {
                $table->dropColumn('basis_qty');
            }

            $table->double('qty', 15, 4)->nullable()->default(0)->change();
        });
    }
};
