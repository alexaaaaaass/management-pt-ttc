<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('master_items')) {
            return;
        }

        Schema::table('master_items', function (Blueprint $table) {
            if (! Schema::hasColumn('master_items', 'harga_standar')) {
                $table->decimal('harga_standar', 15, 2)->nullable()->default(null)->after('berat');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('master_items')) {
            return;
        }

        Schema::table('master_items', function (Blueprint $table) {
            if (Schema::hasColumn('master_items', 'harga_standar')) {
                $table->dropColumn('harga_standar');
            }
        });
    }
};
