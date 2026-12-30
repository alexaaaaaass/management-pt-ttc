<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('finish_good_items')) {
            return;
        }

        Schema::table('finish_good_items', function (Blueprint $table) {
            if (! Schema::hasColumn('finish_good_items', 'tax_type')) {
                $table->string('tax_type', 20)->default('PPN')->after('type_item_id');
                $table->index('tax_type', 'finish_good_items_tax_type_idx');
            }
        });

        DB::table('finish_good_items')
            ->whereNull('tax_type')
            ->orWhere('tax_type', '')
            ->update(['tax_type' => 'PPN']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('finish_good_items') || ! Schema::hasColumn('finish_good_items', 'tax_type')) {
            return;
        }

        Schema::table('finish_good_items', function (Blueprint $table) {
            $table->dropIndex('finish_good_items_tax_type_idx');
            $table->dropColumn('tax_type');
        });
    }
};
