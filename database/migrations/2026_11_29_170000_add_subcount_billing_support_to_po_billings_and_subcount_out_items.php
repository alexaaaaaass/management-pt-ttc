<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Subcount Out Items: tambah kolom opsional Estimasi Ongkos Jasa per satuan
        if (Schema::hasTable('subcount_out_items') && ! Schema::hasColumn('subcount_out_items', 'harga_jasa')) {
            Schema::table('subcount_out_items', function (Blueprint $table) {
                $table->decimal('harga_jasa', 18, 2)->nullable()->default(0)->after('qty');
            });
        }

        // 2. PO Billings: dukung 2 sumber (PO_LPB & SUBCOUNT_IN) + PPN rate & PPh 23
        if (Schema::hasTable('po_billings')) {
            Schema::table('po_billings', function (Blueprint $table) {
                $table->dropForeign('po_billings_penerimaan_barang_id_foreign');
                $table->dropForeign('po_billings_purchase_order_id_foreign');
            });

            DB::statement('ALTER TABLE `po_billings` MODIFY `penerimaan_barang_id` BIGINT UNSIGNED NULL');
            DB::statement('ALTER TABLE `po_billings` MODIFY `purchase_order_id` BIGINT UNSIGNED NULL');

            Schema::table('po_billings', function (Blueprint $table) {
                if (! Schema::hasColumn('po_billings', 'source_type')) {
                    $table->string('source_type', 30)->default('PO_LPB')->after('kode_tagihan');
                    $table->index('source_type', 'po_billings_source_type_index');
                }
                if (! Schema::hasColumn('po_billings', 'subcount_in_id')) {
                    $table->unsignedBigInteger('subcount_in_id')->nullable()->after('purchase_order_id');
                    $table->unique('subcount_in_id', 'po_billings_subcount_in_id_unique');
                    $table->foreign('subcount_in_id', 'po_billings_subcount_in_id_foreign')
                        ->references('id')->on('subcount_ins')->nullOnDelete();
                }
                if (! Schema::hasColumn('po_billings', 'subcount_out_id')) {
                    $table->unsignedBigInteger('subcount_out_id')->nullable()->after('subcount_in_id');
                    $table->foreign('subcount_out_id', 'po_billings_subcount_out_id_foreign')
                        ->references('id')->on('subcount_outs')->nullOnDelete();
                }
                if (! Schema::hasColumn('po_billings', 'ppn_rate')) {
                    $table->decimal('ppn_rate', 5, 2)->nullable()->after('total_barang');
                }
                if (! Schema::hasColumn('po_billings', 'pph23_rate')) {
                    $table->decimal('pph23_rate', 5, 2)->default(0)->after('ppn');
                }
                if (! Schema::hasColumn('po_billings', 'pph23')) {
                    $table->decimal('pph23', 18, 2)->default(0)->after('pph23_rate');
                }

                $table->foreign('penerimaan_barang_id', 'po_billings_penerimaan_barang_id_foreign')
                    ->references('id')->on('penerimaan_barangs')->nullOnDelete();
                $table->foreign('purchase_order_id', 'po_billings_purchase_order_id_foreign')
                    ->references('id')->on('purchase_orders')->nullOnDelete();
            });
        }

        // 3. PO Billing Items: item_id nullable + link ke subcount_in_item_id, spk_id, finish_good_item_id
        if (Schema::hasTable('po_billing_items')) {
            DB::statement('ALTER TABLE `po_billing_items` MODIFY `item_id` BIGINT UNSIGNED NULL');

            Schema::table('po_billing_items', function (Blueprint $table) {
                if (! Schema::hasColumn('po_billing_items', 'subcount_in_item_id')) {
                    $table->unsignedBigInteger('subcount_in_item_id')->nullable()->after('item_id');
                    $table->foreign('subcount_in_item_id', 'po_billing_items_subcount_in_item_id_foreign')
                        ->references('id')->on('subcount_in_items')->nullOnDelete();
                }
                if (! Schema::hasColumn('po_billing_items', 'spk_id')) {
                    $table->unsignedBigInteger('spk_id')->nullable()->after('subcount_in_item_id');
                    $table->foreign('spk_id', 'po_billing_items_spk_id_foreign')
                        ->references('id')->on('master_spk')->nullOnDelete();
                }
                if (! Schema::hasColumn('po_billing_items', 'finish_good_item_id')) {
                    $table->unsignedBigInteger('finish_good_item_id')->nullable()->after('spk_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('po_billing_items')) {
            Schema::table('po_billing_items', function (Blueprint $table) {
                if (Schema::hasColumn('po_billing_items', 'subcount_in_item_id')) {
                    $table->dropForeign('po_billing_items_subcount_in_item_id_foreign');
                    $table->dropColumn('subcount_in_item_id');
                }
                if (Schema::hasColumn('po_billing_items', 'spk_id')) {
                    $table->dropForeign('po_billing_items_spk_id_foreign');
                    $table->dropColumn('spk_id');
                }
                if (Schema::hasColumn('po_billing_items', 'finish_good_item_id')) {
                    $table->dropColumn('finish_good_item_id');
                }
            });
        }

        if (Schema::hasTable('po_billings')) {
            Schema::table('po_billings', function (Blueprint $table) {
                if (Schema::hasColumn('po_billings', 'subcount_in_id')) {
                    $table->dropForeign('po_billings_subcount_in_id_foreign');
                    $table->dropUnique('po_billings_subcount_in_id_unique');
                    $table->dropColumn('subcount_in_id');
                }
                if (Schema::hasColumn('po_billings', 'subcount_out_id')) {
                    $table->dropForeign('po_billings_subcount_out_id_foreign');
                    $table->dropColumn('subcount_out_id');
                }
                if (Schema::hasColumn('po_billings', 'source_type')) {
                    $table->dropIndex('po_billings_source_type_index');
                    $table->dropColumn('source_type');
                }
                foreach (['ppn_rate', 'pph23_rate', 'pph23'] as $col) {
                    if (Schema::hasColumn('po_billings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('subcount_out_items') && Schema::hasColumn('subcount_out_items', 'harga_jasa')) {
            Schema::table('subcount_out_items', function (Blueprint $table) {
                $table->dropColumn('harga_jasa');
            });
        }
    }
};
