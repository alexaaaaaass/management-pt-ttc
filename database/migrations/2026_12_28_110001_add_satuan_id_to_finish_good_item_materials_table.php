<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('finish_good_item_materials')) {
            Schema::table('finish_good_item_materials', function (Blueprint $table) {
                if (! Schema::hasColumn('finish_good_item_materials', 'satuan_id')) {
                    $table->unsignedBigInteger('satuan_id')->nullable()->after('basis_qty');
                    $table->index('satuan_id', 'fg_materials_satuan_id_idx');
                }
            });
        }

        // Lengkapi daftar satuan umum percetakan & manufaktur secara idempoten (jika belum ada)
        if (Schema::hasTable('master_satuans')) {
            $defaults = [
                ['kode_satuan' => 'GR', 'nama_satuan' => 'Gram (g)'],
                ['kode_satuan' => 'KG', 'nama_satuan' => 'Kilogram (Kg)'],
                ['kode_satuan' => 'ML', 'nama_satuan' => 'Mililiter (ml)'],
                ['kode_satuan' => 'LTR', 'nama_satuan' => 'Liter (L)'],
                ['kode_satuan' => 'MTR', 'nama_satuan' => 'Meter (m)'],
                ['kode_satuan' => 'CM', 'nama_satuan' => 'Centimeter (cm)'],
                ['kode_satuan' => 'ROLL', 'nama_satuan' => 'Roll'],
                ['kode_satuan' => 'KLG', 'nama_satuan' => 'Kaleng'],
                ['kode_satuan' => 'JRG', 'nama_satuan' => 'Jerigen'],
                ['kode_satuan' => 'BOX', 'nama_satuan' => 'Box / Karton'],
            ];

            $now = now();
            foreach ($defaults as $unit) {
                $exists = DB::table('master_satuans')
                    ->where('kode_satuan', $unit['kode_satuan'])
                    ->orWhereRaw('LOWER(nama_satuan) = ?', [strtolower($unit['nama_satuan'])])
                    ->exists();

                if (! $exists) {
                    DB::table('master_satuans')->insert([
                        'kode_satuan' => $unit['kode_satuan'],
                        'nama_satuan' => $unit['nama_satuan'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('finish_good_item_materials') && Schema::hasColumn('finish_good_item_materials', 'satuan_id')) {
            Schema::table('finish_good_item_materials', function (Blueprint $table) {
                $table->dropIndex('fg_materials_satuan_id_idx');
                $table->dropColumn('satuan_id');
            });
        }
    }
};
