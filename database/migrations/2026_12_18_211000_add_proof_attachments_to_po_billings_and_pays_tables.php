<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('po_billings')) {
            Schema::table('po_billings', function (Blueprint $table) {
                if (! Schema::hasColumn('po_billings', 'bukti_tagihan')) {
                    $table->string('bukti_tagihan', 255)
                        ->nullable()
                        ->after('keterangan');
                }
                if (! Schema::hasColumn('po_billings', 'bukti_dp')) {
                    $table->string('bukti_dp', 255)
                        ->nullable()
                        ->after('bukti_tagihan');
                }
            });
        }

        if (Schema::hasTable('po_bill_pays') && ! Schema::hasColumn('po_bill_pays', 'bukti_pembayaran')) {
            Schema::table('po_bill_pays', function (Blueprint $table) {
                $table->string('bukti_pembayaran', 255)
                    ->nullable()
                    ->after('keterangan');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('po_bill_pays') && Schema::hasColumn('po_bill_pays', 'bukti_pembayaran')) {
            Schema::table('po_bill_pays', function (Blueprint $table) {
                $table->dropColumn('bukti_pembayaran');
            });
        }

        if (Schema::hasTable('po_billings')) {
            Schema::table('po_billings', function (Blueprint $table) {
                $cols = array_filter(
                    ['bukti_dp', 'bukti_tagihan'],
                    fn (string $c) => Schema::hasColumn('po_billings', $c)
                );
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
