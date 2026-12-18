<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inv_payments') && ! Schema::hasColumn('inv_payments', 'bukti_pembayaran')) {
            Schema::table('inv_payments', function (Blueprint $table) {
                $table->string('bukti_pembayaran', 255)
                    ->nullable()
                    ->after('keterangan');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('inv_payments') && Schema::hasColumn('inv_payments', 'bukti_pembayaran')) {
            Schema::table('inv_payments', function (Blueprint $table) {
                $table->dropColumn('bukti_pembayaran');
            });
        }
    }
};
