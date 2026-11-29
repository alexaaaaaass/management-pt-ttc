<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('coa_monthly_balances')) {
            Schema::create('coa_monthly_balances', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('coa_id');
                $table->char('periode', 7); // Format: YYYY-MM
                $table->decimal('total_debit', 20, 2)->default(0);
                $table->decimal('total_kredit', 20, 2)->default(0);
                $table->unsignedInteger('tx_count')->default(0);
                $table->timestamps();

                $table->unique(['coa_id', 'periode'], 'uq_coa_monthly_coa_periode');
                $table->index(['periode', 'coa_id'], 'idx_coa_monthly_periode_coa');
                $table->foreign('coa_id', 'fk_coa_monthly_coa_id')
                    ->references('id')->on('master_coas')->cascadeOnDelete();
            });
        }

        // Backfill ringkasan bulanan langsung dari coa_movements yang sudah ada
        if (Schema::hasTable('coa_movements') && DB::table('coa_movements')->exists()) {
            $now = now()->toDateTimeString();
            DB::statement("
                INSERT INTO coa_monthly_balances (coa_id, periode, total_debit, total_kredit, tx_count, created_at, updated_at)
                SELECT
                    coa_id,
                    DATE_FORMAT(tanggal, '%Y-%m') AS periode,
                    ROUND(COALESCE(SUM(debit), 0), 2) AS total_debit,
                    ROUND(COALESCE(SUM(kredit), 0), 2) AS total_kredit,
                    COUNT(*) AS tx_count,
                    ? AS created_at,
                    ? AS updated_at
                FROM coa_movements
                WHERE tanggal IS NOT NULL
                GROUP BY coa_id, DATE_FORMAT(tanggal, '%Y-%m')
                ON DUPLICATE KEY UPDATE
                    total_debit = VALUES(total_debit),
                    total_kredit = VALUES(total_kredit),
                    tx_count = VALUES(tx_count),
                    updated_at = VALUES(updated_at)
            ", [$now, $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coa_monthly_balances');
    }
};
