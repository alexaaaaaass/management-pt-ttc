<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Composite & covering indexes untuk mempercepat query Dashboard, Finance,
     * Produksi, HRD, dan Polling Notifikasi di environment production.
     * Seluruh operasi bersifat idempoten (aman dijalankan ulang di production).
     */
    public function up(): void
    {
        $indexSpecs = [
            // Treasury & Cash/Bank (bervolume tinggi)
            'trans_kas_banks' => [
                'idx_tkb_tipe_tgl'        => ['tipe_transaksi', 'tanggal_transaksi'],
                'idx_tkb_bank_tgl'        => ['account_bank_id', 'tanggal_transaksi'],
                'idx_tkb_lawan_tgl'       => ['account_lawan_id', 'tanggal_transaksi'],
                'idx_tkb_customer_tipe'   => ['customer_id', 'tipe_transaksi'],
                'idx_tkb_status_tgl'      => ['status', 'tanggal_transaksi'],
            ],
            'trans_kas' => [
                'idx_tk_tipe_tgl'         => ['tipe_transaksi', 'tanggal_transaksi'],
                'idx_tk_kas_tgl'          => ['account_kas_id', 'tanggal_transaksi'],
                'idx_tk_customer_tipe'    => ['customer_id', 'tipe_transaksi'],
                'idx_tk_status_tgl'       => ['status', 'tanggal_transaksi'],
            ],
            'inv_payments' => [
                'idx_invpay_status_tgl'   => ['status', 'tanggal_bayar'],
                'idx_invpay_inv_status'   => ['invoice_id', 'status'],
            ],
            'po_bill_pays' => [
                'idx_pobpay_tgl'          => ['tanggal_pembayaran'],
                'idx_pobpay_bill_tgl'     => ['po_billing_id', 'tanggal_pembayaran'],
            ],
            'operasional_pays' => [
                'idx_oppay_appr_stat_tgl' => ['approval_status', 'status', 'tanggal_transaksi'],
            ],
            'master_coas' => [
                'idx_coa_status_kode'     => ['status', 'kode_akun'],
                'idx_coa_kode_akun'       => ['kode_akun'],
            ],

            // Marketing, Purchasing & Dispatch
            'sales_orders' => [
                'idx_so_del_tgl_po'       => ['deleted_at', 'tanggal_po'],
                'idx_so_del_created'      => ['deleted_at', 'created_at'],
            ],
            'purchase_orders' => [
                'idx_po_date'             => ['po_date'],
                'idx_po_status_date'      => ['status', 'po_date'],
            ],
            'purchase_requests' => [
                'idx_pr_status_created'   => ['status', 'created_at'],
            ],
            'penerimaan_barangs' => [
                'idx_lpb_tgl_terima'      => ['tanggal_terima'],
                'idx_lpb_created'         => ['created_at'],
            ],
            'surat_jalans' => [
                'idx_sj_tgl_created'      => ['tanggal_surat_jalan', 'created_at'],
            ],

            // Produksi & Pra Cetak (mempercepat SPK monitoring & dashboard)
            'printings' => [
                'idx_print_spk_id'        => ['spk_id', 'id'],
                'idx_print_created'       => ['created_at'],
            ],
            'diemakings' => [
                'idx_dm_spk_id'           => ['spk_id', 'id'],
                'idx_dm_created'          => ['created_at'],
            ],
            'master_finishing' => [
                'idx_fin_spk_id'          => ['spk_id', 'id'],
                'idx_fin_created'         => ['created_at'],
            ],
            'pracetak_processes' => [
                'idx_pracetak_status_crt' => ['status', 'created_at'],
            ],
            'master_spk' => [
                'idx_spk_status_created'  => ['status', 'created_at'],
            ],

            // HRD & Sistem Notifikasi (dipakai oleh semua user yang login)
            'karyawans' => [
                'idx_kar_status_pegawai'  => ['status_pegawai'],
            ],
            'notifications' => [
                'idx_notif_owner_read'    => ['notifiable_type', 'notifiable_id', 'read_at'],
            ],
            'master_items' => [
                'idx_mitem_qty_min'       => ['min_stock', 'qty'],
            ],
        ];

        foreach ($indexSpecs as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $indexName => $columns) {
                if (! $this->allColumnsExist($table, $columns)) {
                    continue;
                }
                if ($this->hasIndex($table, $indexName)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName) {
                    $blueprint->index($columns, $indexName);
                });
            }
        }
    }

    public function down(): void
    {
        $indexNamesByTable = [
            'trans_kas_banks'   => ['idx_tkb_tipe_tgl', 'idx_tkb_bank_tgl', 'idx_tkb_lawan_tgl', 'idx_tkb_customer_tipe', 'idx_tkb_status_tgl'],
            'trans_kas'         => ['idx_tk_tipe_tgl', 'idx_tk_kas_tgl', 'idx_tk_customer_tipe', 'idx_tk_status_tgl'],
            'inv_payments'      => ['idx_invpay_status_tgl', 'idx_invpay_inv_status'],
            'po_bill_pays'      => ['idx_pobpay_tgl', 'idx_pobpay_bill_tgl'],
            'operasional_pays'  => ['idx_oppay_appr_stat_tgl'],
            'master_coas'       => ['idx_coa_status_kode', 'idx_coa_kode_akun'],
            'sales_orders'      => ['idx_so_del_tgl_po', 'idx_so_del_created'],
            'purchase_orders'   => ['idx_po_date', 'idx_po_status_date'],
            'purchase_requests' => ['idx_pr_status_created'],
            'penerimaan_barangs'=> ['idx_lpb_tgl_terima', 'idx_lpb_created'],
            'surat_jalans'      => ['idx_sj_tgl_created'],
            'printings'         => ['idx_print_spk_id', 'idx_print_created'],
            'diemakings'        => ['idx_dm_spk_id', 'idx_dm_created'],
            'master_finishing'  => ['idx_fin_spk_id', 'idx_fin_created'],
            'pracetak_processes'=> ['idx_pracetak_status_crt'],
            'master_spk'        => ['idx_spk_status_created'],
            'karyawans'         => ['idx_kar_status_pegawai'],
            'notifications'     => ['idx_notif_owner_read'],
            'master_items'      => ['idx_mitem_qty_min'],
        ];

        foreach ($indexNamesByTable as $table => $indexNames) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexNames as $indexName) {
                if (! $this->hasIndex($table, $indexName)) {
                    continue;
                }
                Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                    $blueprint->dropIndex($indexName);
                });
            }
        }
    }

    protected function allColumnsExist(string $table, array $columns): bool
    {
        foreach ($columns as $col) {
            if (! Schema::hasColumn($table, $col)) {
                return false;
            }
        }

        return true;
    }

    protected function hasIndex(string $table, string $indexName): bool
    {
        $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);

        return ! empty($rows);
    }
};
