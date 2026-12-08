<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('operasional_pays') && ! Schema::hasColumn('operasional_pays', 'bukti_struk')) {
            Schema::table('operasional_pays', function (Blueprint $table) {
                $table->string('bukti_struk')->nullable()->after('keterangan');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('operasional_pays') && Schema::hasColumn('operasional_pays', 'bukti_struk')) {
            Schema::table('operasional_pays', function (Blueprint $table) {
                $table->dropColumn('bukti_struk');
            });
        }
    }
};
