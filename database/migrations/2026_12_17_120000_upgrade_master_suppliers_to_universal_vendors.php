<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('master_suppliers')) {
            Schema::table('master_suppliers', function (Blueprint $table) {
                if (! Schema::hasColumn('master_suppliers', 'kategori_vendor')) {
                    $table->string('kategori_vendor', 30)
                        ->default('MATERIAL')
                        ->after('nama_supplier')
                        ->index();
                }

                if (! Schema::hasColumn('master_suppliers', 'pic_nama')) {
                    $table->string('pic_nama', 100)->nullable()->after('alamat');
                }
                if (! Schema::hasColumn('master_suppliers', 'no_telp')) {
                    $table->string('no_telp', 40)->nullable()->after('pic_nama');
                }
                if (! Schema::hasColumn('master_suppliers', 'email')) {
                    $table->string('email', 120)->nullable()->after('no_telp');
                }

                if (! Schema::hasColumn('master_suppliers', 'nama_bank')) {
                    $table->string('nama_bank', 80)->nullable()->after('email');
                }
                if (! Schema::hasColumn('master_suppliers', 'atas_nama_rekening')) {
                    $table->string('atas_nama_rekening', 120)->nullable()->after('nama_bank');
                }
                if (! Schema::hasColumn('master_suppliers', 'no_rekening')) {
                    $table->string('no_rekening', 60)->nullable()->after('atas_nama_rekening');
                }

                if (! Schema::hasColumn('master_suppliers', 'npwp')) {
                    $table->string('npwp', 40)->nullable()->after('no_rekening');
                }
                if (! Schema::hasColumn('master_suppliers', 'is_pkp')) {
                    $table->boolean('is_pkp')->default(false)->after('npwp');
                }
                if (! Schema::hasColumn('master_suppliers', 'default_pph23_rate')) {
                    $table->decimal('default_pph23_rate', 5, 2)->default(0)->after('is_pkp');
                }
                if (! Schema::hasColumn('master_suppliers', 'termin_hari')) {
                    $table->unsignedSmallInteger('termin_hari')->default(30)->after('default_pph23_rate');
                }
                if (! Schema::hasColumn('master_suppliers', 'default_coa_beban_id')) {
                    $table->foreignId('default_coa_beban_id')
                        ->nullable()
                        ->after('termin_hari')
                        ->constrained('master_coas')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('master_suppliers', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('default_coa_beban_id')->index();
                }
            });

            // Backfill kategori_vendor untuk data existing agar langsung terklasifikasi rapi
            DB::table('master_suppliers')
                ->whereRaw("LOWER(COALESCE(jenis_supplier, '')) LIKE '%subcount%' OR LOWER(COALESCE(jenis_supplier, '')) LIKE '%maklo%'")
                ->update([
                    'kategori_vendor'    => 'SUBCOUNT',
                    'default_pph23_rate' => 2.00,
                ]);

            DB::table('master_suppliers')
                ->where('kategori_vendor', 'MATERIAL')
                ->whereRaw("LOWER(COALESCE(jenis_supplier, '')) LIKE '%jasa%' OR LOWER(COALESCE(jenis_supplier, '')) LIKE '%servis%' OR LOWER(COALESCE(jenis_supplier, '')) LIKE '%service%' OR LOWER(COALESCE(jenis_supplier, '')) LIKE '%ekspedisi%' OR LOWER(COALESCE(jenis_supplier, '')) LIKE '%logistik%' OR LOWER(COALESCE(jenis_supplier, '')) LIKE '%maintenance%' OR LOWER(COALESCE(jenis_supplier, '')) LIKE '%konsultan%'")
                ->update([
                    'kategori_vendor'    => 'JASA',
                    'default_pph23_rate' => 2.00,
                ]);
        }

        if (Schema::hasTable('trans_kas_banks') && ! Schema::hasColumn('trans_kas_banks', 'supplier_id')) {
            Schema::table('trans_kas_banks', function (Blueprint $table) {
                $table->foreignId('supplier_id')
                    ->nullable()
                    ->after('customer_id')
                    ->constrained('master_suppliers')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('trans_kas') && ! Schema::hasColumn('trans_kas', 'supplier_id')) {
            Schema::table('trans_kas', function (Blueprint $table) {
                $table->foreignId('supplier_id')
                    ->nullable()
                    ->after('customer_id')
                    ->constrained('master_suppliers')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('operasional_pays') && ! Schema::hasColumn('operasional_pays', 'supplier_id')) {
            Schema::table('operasional_pays', function (Blueprint $table) {
                $table->foreignId('supplier_id')
                    ->nullable()
                    ->after('karyawan_id')
                    ->constrained('master_suppliers')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('po_billings') && ! Schema::hasColumn('po_billings', 'coa_beban_id')) {
            Schema::table('po_billings', function (Blueprint $table) {
                $table->foreignId('coa_beban_id')
                    ->nullable()
                    ->after('supplier_id')
                    ->constrained('master_coas')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('po_billings') && Schema::hasColumn('po_billings', 'coa_beban_id')) {
            Schema::table('po_billings', fn (Blueprint $table) => $table->dropConstrainedForeignId('coa_beban_id'));
        }

        if (Schema::hasTable('operasional_pays') && Schema::hasColumn('operasional_pays', 'supplier_id')) {
            Schema::table('operasional_pays', fn (Blueprint $table) => $table->dropConstrainedForeignId('supplier_id'));
        }

        if (Schema::hasTable('trans_kas') && Schema::hasColumn('trans_kas', 'supplier_id')) {
            Schema::table('trans_kas', fn (Blueprint $table) => $table->dropConstrainedForeignId('supplier_id'));
        }

        if (Schema::hasTable('trans_kas_banks') && Schema::hasColumn('trans_kas_banks', 'supplier_id')) {
            Schema::table('trans_kas_banks', fn (Blueprint $table) => $table->dropConstrainedForeignId('supplier_id'));
        }

        if (Schema::hasTable('master_suppliers')) {
            Schema::table('master_suppliers', function (Blueprint $table) {
                if (Schema::hasColumn('master_suppliers', 'default_coa_beban_id')) {
                    $table->dropConstrainedForeignId('default_coa_beban_id');
                }

                $cols = array_filter([
                    'is_active',
                    'termin_hari',
                    'default_pph23_rate',
                    'is_pkp',
                    'npwp',
                    'no_rekening',
                    'atas_nama_rekening',
                    'nama_bank',
                    'email',
                    'no_telp',
                    'pic_nama',
                    'kategori_vendor',
                ], fn (string $c) => Schema::hasColumn('master_suppliers', $c));

                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
