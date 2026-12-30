<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<int, string> */
    private array $tables = [
        'master_printings',
        'mesin_die_makings',
        'mesin_finishing',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'nilai_perolehan')) {
                    $table->decimal('nilai_perolehan', 18, 2)->default(0);
                }
                if (! Schema::hasColumn($tableName, 'nilai_residu')) {
                    $table->decimal('nilai_residu', 18, 2)->default(0);
                }
                if (! Schema::hasColumn($tableName, 'umur_ekonomis_bulan')) {
                    $table->unsignedSmallInteger('umur_ekonomis_bulan')->default(60);
                }
                if (! Schema::hasColumn($tableName, 'jam_kerja_per_bulan')) {
                    $table->decimal('jam_kerja_per_bulan', 8, 2)->default(176.00);
                }
                if (! Schema::hasColumn($tableName, 'tarif_penyusutan_per_jam_override')) {
                    $table->decimal('tarif_penyusutan_per_jam_override', 15, 2)->nullable()->default(null);
                }
                if (! Schema::hasColumn($tableName, 'biaya_listrik_per_jam')) {
                    $table->decimal('biaya_listrik_per_jam', 15, 2)->default(0);
                }
                if (! Schema::hasColumn($tableName, 'biaya_maintenance_per_jam')) {
                    $table->decimal('biaya_maintenance_per_jam', 15, 2)->default(0);
                }
                if (! Schema::hasColumn($tableName, 'biaya_operator_per_jam')) {
                    $table->decimal('biaya_operator_per_jam', 15, 2)->default(0);
                }
                if (! Schema::hasColumn($tableName, 'kecepatan_standar')) {
                    $table->decimal('kecepatan_standar', 10, 2)->default(0);
                }
                if (! Schema::hasColumn($tableName, 'waktu_setup_default')) {
                    $table->decimal('waktu_setup_default', 8, 2)->default(60.00);
                }
            });
        }
    }

    public function down(): void
    {
        $columns = [
            'nilai_perolehan',
            'nilai_residu',
            'umur_ekonomis_bulan',
            'jam_kerja_per_bulan',
            'tarif_penyusutan_per_jam_override',
            'biaya_listrik_per_jam',
            'biaya_maintenance_per_jam',
            'biaya_operator_per_jam',
            'kecepatan_standar',
            'waktu_setup_default',
        ];

        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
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
