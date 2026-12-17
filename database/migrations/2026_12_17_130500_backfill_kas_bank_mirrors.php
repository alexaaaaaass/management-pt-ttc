<?php

use App\Services\Finance\TreasuryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('trans_kas')
            || ! Schema::hasTable('trans_kas_banks')
            || ! Schema::hasColumn('trans_kas', 'mirror_source_type')
            || ! Schema::hasColumn('trans_kas_banks', 'mirror_source_type')
        ) {
            return;
        }

        app(TreasuryService::class)->backfillMissingMirrors();
    }

    public function down(): void
    {
        // Non-destructive: biarkan mirror historis atau hapus manual jika rollback migrasi sebelumnya
    }
};
