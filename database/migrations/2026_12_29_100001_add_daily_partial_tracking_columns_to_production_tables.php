<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<int, string> */
    private array $tables = [
        'printings',
        'diemakings',
        'master_finishing',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'shift')) {
                    $table->string('shift', 30)->default('Shift 1')->after('tanggal_entri');
                }
                if (! Schema::hasColumn($tableName, 'laporan_ke')) {
                    $table->unsignedSmallInteger('laporan_ke')->default(1)->after('status_laporan');
                }
                if (! Schema::hasColumn($tableName, 'jam_mulai')) {
                    $table->time('jam_mulai')->nullable()->after('shift');
                }
                if (! Schema::hasColumn($tableName, 'jam_selesai')) {
                    $table->time('jam_selesai')->nullable()->after('jam_mulai');
                }
                if (! Schema::hasColumn($tableName, 'is_tanpa_hasil_baik')) {
                    $table->boolean('is_tanpa_hasil_baik')->default(false)->after('hasil_baik');
                }
            });

            // Tambahkan index performa untuk query laporan produksi harian per tanggal & status
            $indexName = "{$tableName}_tgl_status_idx";
            try {
                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->index(['tanggal_entri', 'status_laporan'], $indexName);
                });
            } catch (\Throwable) {
                // Abaikan bila index sudah tersedia pada environment tertentu
            }
        }
    }

    public function down(): void
    {
        $columns = ['shift', 'laporan_ke', 'jam_mulai', 'jam_selesai', 'is_tanpa_hasil_baik'];

        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $indexName = "{$tableName}_tgl_status_idx";
            try {
                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->dropIndex($indexName);
                });
            } catch (\Throwable) {
                // Abaikan bila index tidak ada
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $columns) {
                $existing = array_values(array_filter(
                    $columns,
                    fn (string $col) => Schema::hasColumn($tableName, $col)
                ));

                if (! empty($existing)) {
                    $table->dropColumn($existing);
                }
            });
        }
    }
};
