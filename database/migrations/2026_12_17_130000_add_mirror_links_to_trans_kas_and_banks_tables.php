<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['trans_kas', 'trans_kas_banks'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'mirror_source_type')) {
                    $table->string('mirror_source_type', 30)->nullable()->after('status');
                }
                if (! Schema::hasColumn($tableName, 'mirror_source_id')) {
                    $table->unsignedBigInteger('mirror_source_id')->nullable()->after('mirror_source_type');
                }
                if (! Schema::hasColumn($tableName, 'mirror_source_code')) {
                    $table->string('mirror_source_code', 60)->nullable()->after('mirror_source_id');
                }
            });

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $indexName = "{$tableName}_mirror_source_idx";
                try {
                    $table->index(['mirror_source_type', 'mirror_source_id'], $indexName);
                } catch (\Throwable) {
                    // Index already exists
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['trans_kas', 'trans_kas_banks'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                try {
                    $table->dropIndex("{$tableName}_mirror_source_idx");
                } catch (\Throwable) {
                    // Index absent
                }

                $cols = array_filter(
                    ['mirror_source_code', 'mirror_source_id', 'mirror_source_type'],
                    fn (string $c) => Schema::hasColumn($tableName, $c)
                );
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
