<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected function hasIndex(string $table, string $indexName): bool
    {
        if (DB::getDriverName() === 'mysql') {
            $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);

            return count($rows) > 0;
        }

        return false;
    }

    protected function addTaxTypeColumn(string $table, ?string $after = null, string $column = 'tax_type'): void
    {
        if (! Schema::hasTable($table) || Schema::hasColumn($table, $column)) {
            return;
        }

        Schema::table($table, function (Blueprint $t) use ($table, $after, $column) {
            $col = $t->string($column, 20)->default('PPN');
            if ($after && Schema::hasColumn($table, $after)) {
                $col->after($after);
            }
            $t->index($column, "{$table}_{$column}_idx");
        });
    }

    public function up(): void
    {
        // 1. Customer default tax_type + Marketing & PPIC documents
        $this->addTaxTypeColumn('customers', 'nama_customer', 'default_tax_type');
        $this->addTaxTypeColumn('order_confirmations', 'customer_id');
        $this->addTaxTypeColumn('sales_orders', 'order_type');
        $this->addTaxTypeColumn('master_spk', 'sales_order_id');

        // 2. Purchasing & Receiving documents
        $this->addTaxTypeColumn('purchase_requests', 'tanggal_pr');
        $this->addTaxTypeColumn('purchase_orders', 'po_type');
        $this->addTaxTypeColumn('penerimaan_barangs', 'purchase_order_id');

        // 3. IMR, Subcount, Pracetak, & Dispatch documents
        $this->addTaxTypeColumn('imr_printing', 'spk_id');
        $this->addTaxTypeColumn('imr_finishes', 'spk_id');
        $this->addTaxTypeColumn('subcount_outs', 'supplier_id');
        $this->addTaxTypeColumn('subcount_ins', 'supplier_id');
        $this->addTaxTypeColumn('pracetak_penerimaans', 'tanggal_terima');
        $this->addTaxTypeColumn('pracetak_processes', 'spk_id');
        $this->addTaxTypeColumn('surat_jalans', 'sales_order_id');

        // 4. MaterialStock: UNIQUE(item_id) -> UNIQUE(item_id, tax_type)
        if (Schema::hasTable('material_stocks')) {
            if (! Schema::hasColumn('material_stocks', 'tax_type')) {
                Schema::table('material_stocks', function (Blueprint $table) {
                    $table->string('tax_type', 20)->default('PPN')->after('item_id');
                });
            }

            if (! $this->hasIndex('material_stocks', 'material_stocks_item_tax_unique')) {
                Schema::table('material_stocks', function (Blueprint $table) {
                    $table->unique(['item_id', 'tax_type'], 'material_stocks_item_tax_unique');
                });
            }

            if ($this->hasIndex('material_stocks', 'material_stocks_item_id_unique')) {
                Schema::table('material_stocks', function (Blueprint $table) {
                    $table->dropUnique('material_stocks_item_id_unique');
                });
            }
        }

        // 5. MaterialMovement: add tax_type + composite index
        if (Schema::hasTable('material_movements')) {
            if (! Schema::hasColumn('material_movements', 'tax_type')) {
                Schema::table('material_movements', function (Blueprint $table) {
                    $table->string('tax_type', 20)->default('PPN')->after('item_id');
                });
            }

            if (! $this->hasIndex('material_movements', 'material_movements_item_tax_idx')) {
                Schema::table('material_movements', function (Blueprint $table) {
                    $table->index(['item_id', 'tax_type', 'created_at'], 'material_movements_item_tax_idx');
                });
            }
        }

        // 6. FinishGoodStock: UNIQUE(finish_good_item_id) -> UNIQUE(finish_good_item_id, tax_type)
        if (Schema::hasTable('finish_good_stocks')) {
            if (! Schema::hasColumn('finish_good_stocks', 'tax_type')) {
                Schema::table('finish_good_stocks', function (Blueprint $table) {
                    $table->string('tax_type', 20)->default('PPN')->after('finish_good_item_id');
                });
            }

            if (! $this->hasIndex('finish_good_stocks', 'finish_good_stocks_item_tax_unique')) {
                Schema::table('finish_good_stocks', function (Blueprint $table) {
                    $table->unique(['finish_good_item_id', 'tax_type'], 'finish_good_stocks_item_tax_unique');
                });
            }

            if ($this->hasIndex('finish_good_stocks', 'finish_good_stocks_finish_good_item_id_unique')) {
                Schema::table('finish_good_stocks', function (Blueprint $table) {
                    $table->dropUnique('finish_good_stocks_finish_good_item_id_unique');
                });
            }
        }

        // 7. FinishGoodMovement: add tax_type + composite index
        if (Schema::hasTable('finish_good_movements')) {
            if (! Schema::hasColumn('finish_good_movements', 'tax_type')) {
                Schema::table('finish_good_movements', function (Blueprint $table) {
                    $table->string('tax_type', 20)->default('PPN')->after('finish_good_item_id');
                });
            }

            if (! $this->hasIndex('finish_good_movements', 'finish_good_movements_item_tax_idx')) {
                Schema::table('finish_good_movements', function (Blueprint $table) {
                    $table->index(['finish_good_item_id', 'tax_type', 'created_at'], 'finish_good_movements_item_tax_idx');
                });
            }
        }

        // 8. PracetakMaterialStock: UNIQUE(master_material_plate_id) -> UNIQUE(master_material_plate_id, tax_type)
        if (Schema::hasTable('pracetak_material_stocks')) {
            if (! Schema::hasColumn('pracetak_material_stocks', 'tax_type')) {
                Schema::table('pracetak_material_stocks', function (Blueprint $table) {
                    $table->string('tax_type', 20)->default('PPN')->after('master_material_plate_id');
                });
            }

            if (! $this->hasIndex('pracetak_material_stocks', 'pracetak_stocks_plate_tax_unique')) {
                Schema::table('pracetak_material_stocks', function (Blueprint $table) {
                    $table->unique(['master_material_plate_id', 'tax_type'], 'pracetak_stocks_plate_tax_unique');
                });
            }

            if ($this->hasIndex('pracetak_material_stocks', 'pracetak_material_stocks_master_material_plate_id_unique')) {
                Schema::table('pracetak_material_stocks', function (Blueprint $table) {
                    $table->dropUnique('pracetak_material_stocks_master_material_plate_id_unique');
                });
            }
        }

        // 9. PracetakMaterialMovement: add tax_type + composite index
        if (Schema::hasTable('pracetak_material_movements')) {
            if (! Schema::hasColumn('pracetak_material_movements', 'tax_type')) {
                Schema::table('pracetak_material_movements', function (Blueprint $table) {
                    $table->string('tax_type', 20)->default('PPN')->after('master_material_plate_id');
                });
            }

            if (! $this->hasIndex('pracetak_material_movements', 'pracetak_movements_plate_tax_idx')) {
                Schema::table('pracetak_material_movements', function (Blueprint $table) {
                    $table->index(['master_material_plate_id', 'tax_type', 'tanggal'], 'pracetak_movements_plate_tax_idx');
                });
            }
        }

        // 10. Intelligent backfill for existing PO & LPB rows (PO with ppn = 0 -> NON_PPN)
        if (Schema::hasTable('purchase_orders') && Schema::hasColumn('purchase_orders', 'ppn')) {
            DB::table('purchase_orders')
                ->whereRaw('COALESCE(ppn, 0) <= 0')
                ->update(['tax_type' => 'NON_PPN']);

            if (Schema::hasTable('penerimaan_barangs')) {
                DB::statement("
                    UPDATE penerimaan_barangs pb
                    INNER JOIN purchase_orders po ON po.id = pb.purchase_order_id
                    SET pb.tax_type = po.tax_type
                ");
            }
        }
    }

    public function down(): void
    {
        // Note: Down migration drops tax_type columns safely where non-duplicate.
        $tables = [
            ['customers', 'default_tax_type'],
            ['order_confirmations', 'tax_type'],
            ['sales_orders', 'tax_type'],
            ['master_spk', 'tax_type'],
            ['purchase_requests', 'tax_type'],
            ['purchase_orders', 'tax_type'],
            ['penerimaan_barangs', 'tax_type'],
            ['imr_printing', 'tax_type'],
            ['imr_finishes', 'tax_type'],
            ['subcount_outs', 'tax_type'],
            ['subcount_ins', 'tax_type'],
            ['pracetak_penerimaans', 'tax_type'],
            ['pracetak_processes', 'tax_type'],
            ['surat_jalans', 'tax_type'],
            ['material_movements', 'tax_type'],
            ['finish_good_movements', 'tax_type'],
            ['pracetak_material_movements', 'tax_type'],
        ];

        foreach ($tables as [$tbl, $col]) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, $col)) {
                Schema::table($tbl, function (Blueprint $t) use ($col) {
                    $t->dropColumn($col);
                });
            }
        }
    }
};
