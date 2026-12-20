<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('operasional_pays')) {
            Schema::table('operasional_pays', function (Blueprint $table) {
                if (! Schema::hasColumn('operasional_pays', 'departemen_id')) {
                    $table->unsignedBigInteger('departemen_id')->nullable()->after('karyawan_id');
                    $table->index('departemen_id', 'operasional_pays_departemen_idx');
                }

                if (! Schema::hasColumn('operasional_pays', 'penerima_nama')) {
                    $table->string('penerima_nama', 150)->nullable()->after('supplier_id');
                }

                if (! Schema::hasColumn('operasional_pays', 'approval_status')) {
                    $table->string('approval_status', 20)->default('APPROVED')->after('status');
                    $table->index('approval_status', 'operasional_pays_approval_status_idx');
                }

                if (! Schema::hasColumn('operasional_pays', 'requested_by')) {
                    $table->unsignedBigInteger('requested_by')->nullable()->after('approval_status');
                    $table->index('requested_by', 'operasional_pays_requested_by_idx');
                }

                if (! Schema::hasColumn('operasional_pays', 'approved_by')) {
                    $table->unsignedBigInteger('approved_by')->nullable()->after('requested_by');
                }

                if (! Schema::hasColumn('operasional_pays', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by');
                }

                if (! Schema::hasColumn('operasional_pays', 'approval_notes')) {
                    $table->text('approval_notes')->nullable()->after('approved_at');
                }

                if (! Schema::hasColumn('operasional_pays', 'rejected_by')) {
                    $table->unsignedBigInteger('rejected_by')->nullable()->after('approval_notes');
                }

                if (! Schema::hasColumn('operasional_pays', 'rejected_at')) {
                    $table->timestamp('rejected_at')->nullable()->after('rejected_by');
                }

                if (! Schema::hasColumn('operasional_pays', 'rejected_reason')) {
                    $table->text('rejected_reason')->nullable()->after('rejected_at');
                }
            });

            // Perbaiki bug production: periode varchar(10) terlalu sempit ("December 2026" = 13 char)
            // dan nominal bigint tidak mendukung desimal.
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `operasional_pays` MODIFY `periode` VARCHAR(30) NULL DEFAULT NULL");
                DB::statement("ALTER TABLE `operasional_pays` MODIFY `nominal` DECIMAL(18,2) NOT NULL DEFAULT 0.00");
            }
        }

        if (! Schema::hasTable('operasional_pay_items')) {
            Schema::create('operasional_pay_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('operasional_pay_id')
                    ->constrained('operasional_pays')
                    ->cascadeOnDelete();
                $table->string('nama_item', 200);
                $table->decimal('qty', 12, 2)->default(1);
                $table->string('satuan', 30)->default('pcs');
                $table->decimal('harga_satuan', 18, 2)->default(0);
                $table->decimal('subtotal', 18, 2)->default(0);
                $table->string('catatan', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('operasional_pay_items');

        if (Schema::hasTable('operasional_pays')) {
            Schema::table('operasional_pays', function (Blueprint $table) {
                foreach ([
                    'rejected_reason',
                    'rejected_at',
                    'rejected_by',
                    'approval_notes',
                    'approved_at',
                    'approved_by',
                    'requested_by',
                    'approval_status',
                    'penerima_nama',
                    'departemen_id',
                ] as $col) {
                    if (Schema::hasColumn('operasional_pays', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
