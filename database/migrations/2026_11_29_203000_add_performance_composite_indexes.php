<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Definisi composite index prioritas tinggi untuk mempercepat query
     * Laporan Finance, HRD/Absensi/Payroll, Produksi, Subcount, dan Dispatch.
     *
     * @return array<string, array<string, array<int, string>>>
     */
    protected function indexDefinitions(): array
    {
        return [
            'coa_movements' => [
                'idx_coa_mov_tanggal_coa'     => ['tanggal', 'coa_id'],
                'idx_coa_mov_reftype_tanggal' => ['reference_type', 'tanggal'],
            ],
            'invoices' => [
                'idx_invoices_sisa_tgl'   => ['sisa_tagihan', 'tanggal_invoice'],
                'idx_invoices_status_tgl' => ['status', 'tanggal_invoice'],
            ],
            'po_billings' => [
                'idx_po_billings_src_tgl' => ['source_type', 'tanggal_transaksi'],
            ],
            'absensis' => [
                'idx_absensis_kar_scan' => ['karyawan_id', 'tanggal_scan'],
                'idx_absensis_pin_scan' => ['pin', 'tanggal_scan'],
            ],
            'gajis' => [
                'idx_gajis_periode_status' => ['periode', 'status'],
                'idx_gajis_kar_periode'    => ['karyawan_id', 'periode'],
            ],
            'cutis' => [
                'idx_cutis_status_mulai' => ['status', 'tanggal_mulai'],
            ],
            'izins' => [
                'idx_izins_status_tgl' => ['status', 'tanggal_izin'],
            ],
            'lemburs' => [
                'idx_lemburs_status_tgl' => ['status', 'tanggal_lembur'],
            ],
            'peng_pinjamans' => [
                'idx_pinjamans_status_tgl' => ['status', 'tanggal_pengajuan'],
            ],
            'imr_printing' => [
                'idx_imr_status_created' => ['status', 'created_at'],
                'idx_imr_plate_pending'  => ['request_plate', 'plate_approved', 'plate_issued_at', 'status'],
            ],
            'sales_orders' => [
                'idx_so_type_itemable' => ['order_type', 'itemable_id'],
            ],
            'packagings' => [
                'idx_pkg_spk_transfer' => ['spk_id', 'jenis_transfer'],
            ],
            'subcount_in_items' => [
                'idx_sub_in_out_spk'  => ['subcount_out_id', 'spk_id'],
                'idx_sub_in_out_asal' => ['subcount_out_id', 'item_asal_id'],
            ],
        ];
    }

    protected function indexExists(string $table, string $indexName): bool
    {
        $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);

        return ! empty($rows);
    }

    public function up(): void
    {
        foreach ($this->indexDefinitions() as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($indexes as $indexName => $columns) {
                if (! Schema::hasColumns($tableName, $columns) || $this->indexExists($tableName, $indexName)) {
                    continue;
                }

                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
                    $table->index($columns, $indexName);
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexDefinitions() as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach (array_keys($indexes) as $indexName) {
                if (! $this->indexExists($tableName, $indexName)) {
                    continue;
                }

                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->dropIndex($indexName);
                });
            }
        }
    }
};
