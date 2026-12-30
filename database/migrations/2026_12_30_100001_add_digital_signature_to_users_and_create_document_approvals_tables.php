<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'signature_path')) {
                    $table->string('signature_path', 255)->nullable()->after('password');
                }
                if (! Schema::hasColumn('users', 'signature_title')) {
                    $table->string('signature_title', 120)->nullable()->after('signature_path');
                }
                if (! Schema::hasColumn('users', 'signature_updated_at')) {
                    $table->timestamp('signature_updated_at')->nullable()->after('signature_title');
                }
            });
        }

        if (! Schema::hasTable('document_approvals')) {
            Schema::create('document_approvals', function (Blueprint $table) {
                $table->id();
                $table->string('approvable_type', 191);
                $table->unsignedBigInteger('approvable_id');
                $table->string('slot', 40)->default('primary');
                $table->string('status', 20)->default('APPROVED');
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('approved_name', 120)->nullable();
                $table->string('approved_title', 120)->nullable();
                $table->string('approved_signature_path', 255)->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->text('approval_note')->nullable();
                $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('revoked_at')->nullable();
                $table->text('revoke_reason')->nullable();
                $table->timestamps();

                $table->unique(['approvable_type', 'approvable_id', 'slot'], 'doc_approvals_unique_slot');
                $table->index(['approvable_type', 'approvable_id', 'status'], 'doc_approvals_status_idx');
            });
        }

        if (! Schema::hasTable('document_approval_logs')) {
            Schema::create('document_approval_logs', function (Blueprint $table) {
                $table->id();
                $table->string('approvable_type', 191);
                $table->unsignedBigInteger('approvable_id');
                $table->string('slot', 40)->default('primary');
                $table->string('action', 30);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_name', 120);
                $table->string('actor_title', 120)->nullable();
                $table->text('note')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['approvable_type', 'approvable_id', 'created_at'], 'doc_approval_logs_lookup_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_approval_logs');
        Schema::dropIfExists('document_approvals');

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['signature_path', 'signature_title', 'signature_updated_at'],
                    fn (string $col) => Schema::hasColumn('users', $col)
                ));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
