<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('master_coas')) {
            return;
        }

        Schema::table('master_coas', function (Blueprint $table) {
            if (! Schema::hasColumn('master_coas', 'deleted_by')) {
                $table->unsignedBigInteger('deleted_by')->nullable()->after('updated_at');
            }
            if (! Schema::hasColumn('master_coas', 'deleted_at')) {
                $table->softDeletes()->after('deleted_by');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('master_coas')) {
            return;
        }

        Schema::table('master_coas', function (Blueprint $table) {
            if (Schema::hasColumn('master_coas', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
            if (Schema::hasColumn('master_coas', 'deleted_by')) {
                $table->dropColumn('deleted_by');
            }
        });
    }
};
