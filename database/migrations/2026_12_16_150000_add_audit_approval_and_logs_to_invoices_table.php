<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (! Schema::hasColumn('invoices', 'created_by')) {
                    $table->foreignId('created_by')
                        ->nullable()
                        ->after('dibuat_oleh')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('invoices', 'approval_status')) {
                    $table->string('approval_status', 20)
                        ->default('PENDING')
                        ->after('status');
                }

                if (! Schema::hasColumn('invoices', 'approved_by')) {
                    $table->foreignId('approved_by')
                        ->nullable()
                        ->after('approval_status')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('invoices', 'approved_at')) {
                    $table->timestamp('approved_at')
                        ->nullable()
                        ->after('approved_by');
                }

                if (! Schema::hasColumn('invoices', 'approval_note')) {
                    $table->text('approval_note')
                        ->nullable()
                        ->after('approved_at');
                }
            });
        }

        if (Schema::hasTable('inv_payments')) {
            Schema::table('inv_payments', function (Blueprint $table) {
                if (! Schema::hasColumn('inv_payments', 'created_by')) {
                    $table->foreignId('created_by')
                        ->nullable()
                        ->after('karyawan_id')
                        ->constrained('users')
                        ->nullOnDelete();
                }
            });
        }

        if (! Schema::hasTable('invoice_logs')) {
            Schema::create('invoice_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_name', 150);
                $table->string('action', 50)->index();
                $table->string('title', 255);
                $table->text('description')->nullable();
                $table->json('meta')->nullable();
                $table->timestamp('created_at')->nullable()->useCurrent();

                $table->index(['invoice_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_logs');

        if (Schema::hasTable('inv_payments') && Schema::hasColumn('inv_payments', 'created_by')) {
            Schema::table('inv_payments', function (Blueprint $table) {
                $table->dropConstrainedForeignId('created_by');
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (Schema::hasColumn('invoices', 'approval_note')) {
                    $table->dropColumn('approval_note');
                }
                if (Schema::hasColumn('invoices', 'approved_at')) {
                    $table->dropColumn('approved_at');
                }
                if (Schema::hasColumn('invoices', 'approved_by')) {
                    $table->dropConstrainedForeignId('approved_by');
                }
                if (Schema::hasColumn('invoices', 'approval_status')) {
                    $table->dropColumn('approval_status');
                }
                if (Schema::hasColumn('invoices', 'created_by')) {
                    $table->dropConstrainedForeignId('created_by');
                }
            });
        }
    }
};
