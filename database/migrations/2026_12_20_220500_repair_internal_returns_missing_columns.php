<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('internal_returns')) {
            return;
        }

        Schema::table('internal_returns', function (Blueprint $table) {
            if (! Schema::hasColumn('internal_returns', 'no_return')) {
                $table->string('no_return')->unique()->after('id');
            }
            if (! Schema::hasColumn('internal_returns', 'imr_id')) {
                $table->foreignId('imr_id')
                    ->after('no_return')
                    ->constrained('imr_printing')
                    ->cascadeOnDelete();
            }
            if (! Schema::hasColumn('internal_returns', 'tanggal_return')) {
                $table->date('tanggal_return')->after('imr_id');
            }
            if (! Schema::hasColumn('internal_returns', 'alasan')) {
                $table->text('alasan')->nullable()->after('tanggal_return');
            }
            if (! Schema::hasColumn('internal_returns', 'status')) {
                $table->enum('status', ['draft', 'approved', 'cancel'])->default('draft')->after('alasan');
            }
            if (! Schema::hasColumn('internal_returns', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        // Idempotent repair migration — do not drop columns on rollback to prevent data loss.
    }
};
