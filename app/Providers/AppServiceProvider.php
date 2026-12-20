<?php

namespace App\Providers;

use App\Models\Invoice;
use App\Observers\InvoiceObserver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Urutkan seluruh dropdown relasi Filament (Select::relationship & SelectFilter::relationship)
        // dari data terbaru (id DESC) secara default, sambil tetap menghormati orderBy eksplisit.
        $this->app->singleton(
            \Filament\Support\Services\RelationshipJoiner::class,
            \App\Support\Filament\LatestRelationshipJoiner::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Filament\Forms\Components\TextInput::macro('currencyMask', function (int $precision = 2) {
            /** @var \Filament\Forms\Components\TextInput $this */
            return \App\Support\MoneyHelper::applyMask($this, $precision);
        });

        \Filament\Forms\Components\TextInput::macro('quantityMask', function (int $precision = 0) {
            /** @var \Filament\Forms\Components\TextInput $this */
            return \App\Support\MoneyHelper::applyQuantityMask($this, $precision);
        });

        // Default urutan terbaru di halaman pertama untuk seluruh tabel Filament
        \Filament\Tables\Table::configureUsing(function (\Filament\Tables\Table $table): void {
            $table->defaultSort(function (\Illuminate\Database\Eloquent\Builder $query, string $direction): \Illuminate\Database\Eloquent\Builder {
                if (filled($query->toBase()->orders)) {
                    return $query;
                }

                return $query->orderBy($query->getModel()->getQualifiedKeyName(), $direction);
            }, 'desc');
        });

        Invoice::observe(
            InvoiceObserver::class
        );

        $this->configureProductionHardening();
        $this->registerCacheInvalidationHooks();

        // Jalankan pengecekan skema & perbaikan data satu kali saja (disimpan di storage/app agar tidak terhapus oleh cache:clear / optimize:clear)
        $bootFlagPath = storage_path('app/app_boot_schema_verified_v1.flag');
        if (is_file($bootFlagPath) || is_file(storage_path('framework/cache/app_boot_schema_verified_v1.flag'))) {
            if (! is_file($bootFlagPath)) {
                @file_put_contents($bootFlagPath, now()->toDateTimeString());
            }
            return;
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('sales_orders')) {
                if (! \Illuminate\Support\Facades\Schema::hasColumn('sales_orders', 'product_name')) {
                    \Illuminate\Support\Facades\Schema::table('sales_orders', function (\Illuminate\Database\Schema\Blueprint $table) {
                        $table->string('product_name')->nullable()->after('kode_material');
                    });
                }
                if (! \Illuminate\Support\Facades\Schema::hasColumn('sales_orders', 'order_confirmation_id')) {
                    $ocMig = base_path('database/migrations/2026_10_20_150000_add_order_confirmation_id_to_sales_orders_table.php');
                    if (file_exists($ocMig)) {
                        (require $ocMig)->up();
                    }
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('order_confirmation_items') && ! \Illuminate\Support\Facades\Schema::hasColumn('order_confirmation_items', 'hpp_per_pcs')) {
                $hppMig = base_path('database/migrations/2026_10_31_210000_add_hpp_and_paper_specs_to_order_confirmation_items_table.php');
                if (file_exists($hppMig)) {
                    (require $hppMig)->up();
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('invoices') && ! \Illuminate\Support\Facades\Schema::hasColumn('invoices', 'potongan')) {
                $potMig = base_path('database/migrations/2026_10_07_000000_add_potongan_to_invoices_table.php');
                if (file_exists($potMig)) {
                    (require $potMig)->up();
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('master_coas') && ! \Illuminate\Support\Facades\Schema::hasTable('journal_entries')) {
                $jrnMig = base_path('database/migrations/2026_11_09_000001_create_journal_entries_tables.php');
                if (file_exists($jrnMig)) {
                    (require $jrnMig)->up();
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('master_spk') && ! \Illuminate\Support\Facades\Schema::hasTable('blokir')) {
                \Illuminate\Support\Facades\Schema::create('blokir', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->id();
                    $table->string('no_blokir')->nullable();
                    $table->string('no_spk')->nullable();
                    $table->date('tanggal_blokir')->nullable();
                    $table->string('operator')->nullable();
                    $table->integer('qty_blokir')->default(0);
                    $table->string('customer')->nullable();
                    $table->text('keterangan')->nullable();
                    $table->timestamps();
                });
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('finish_good_items') && ! \Illuminate\Support\Facades\Schema::hasTable('finish_good_stocks')) {
                $fgMig = base_path('database/migrations/2026_11_06_204500_create_finish_good_stocks_and_movements_tables.php');
                if (file_exists($fgMig)) {
                    (require $fgMig)->up();
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('berita_acaras') && ! \Illuminate\Support\Facades\Schema::hasColumn('berita_acaras', 'jenis_penyelesaian')) {
                \Illuminate\Support\Facades\Schema::table('berita_acaras', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->string('jenis_penyelesaian', 50)->nullable()->after('analisa_produksi');
                });
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('sales_orders') && ! \Illuminate\Support\Facades\Schema::hasColumn('sales_orders', 'fulfillment_type')) {
                $bufMig = base_path('database/migrations/2026_11_12_213000_add_buffer_stock_allocation_columns.php');
                if (file_exists($bufMig)) {
                    (require $bufMig)->up();
                } else {
                    \Illuminate\Support\Facades\Schema::table('sales_orders', function (\Illuminate\Database\Schema\Blueprint $table) {
                        if (! \Illuminate\Support\Facades\Schema::hasColumn('sales_orders', 'fulfillment_type')) {
                            $table->string('fulfillment_type', 30)->default('PRODUCTION')->after('order_type');
                        }
                        if (! \Illuminate\Support\Facades\Schema::hasColumn('sales_orders', 'qty_from_stock')) {
                            $table->decimal('qty_from_stock', 18, 2)->default(0.00)->after('qty');
                        }
                        if (! \Illuminate\Support\Facades\Schema::hasColumn('sales_orders', 'qty_to_produce')) {
                            $table->decimal('qty_to_produce', 18, 2)->default(0.00)->after('qty_from_stock');
                        }
                    });
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('finish_good_stocks') && ! \Illuminate\Support\Facades\Schema::hasColumn('finish_good_stocks', 'reserved')) {
                \Illuminate\Support\Facades\Schema::table('finish_good_stocks', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->decimal('reserved', 18, 2)->default(0.00)->after('on_hand');
                });
            }


            if (\Illuminate\Support\Facades\Schema::hasTable('coa_movements') && \Illuminate\Support\Facades\Schema::hasTable('master_coas')) {
                $totalDebit = (float) \Illuminate\Support\Facades\DB::table('coa_movements')->sum('debit');
                $totalKredit = (float) \Illuminate\Support\Facades\DB::table('coa_movements')->sum('kredit');
                if (abs($totalDebit - $totalKredit) >= 0.01) {
                    $treasury = app(\App\Services\Finance\TreasuryService::class);
                    foreach (\App\Models\InvPayment::where('status', 'SUCCESS')->get() as $pay) {
                        $cnt = \App\Models\CoaMovement::where('reference_type', 'INV_PAYMENT')->where('reference_id', $pay->id)->count();
                        if ($cnt < 2) {
                            $treasury->syncInvPayment($pay);
                        }
                    }
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('finish_good_items')) {
                \Illuminate\Support\Facades\DB::table('finish_good_items')
                    ->whereRaw("UPPER(TRIM(nama_barang)) = 'KERTAS IVORY'")
                    ->update(['nama_barang' => 'DAFI 16', 'spesifikasi_kertas' => 'IVORY']);
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('approval_form_items')) {
                \Illuminate\Support\Facades\DB::table('approval_form_items')
                    ->whereRaw("UPPER(TRIM(item_name)) = 'KERTAS IVORY'")
                    ->update(['item_name' => 'DAFI 16']);
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('order_confirmation_items')) {
                \Illuminate\Support\Facades\DB::table('order_confirmation_items')
                    ->whereRaw("UPPER(TRIM(item_name)) = 'KERTAS IVORY'")
                    ->update(['item_name' => 'DAFI 16']);
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('users') && ! \Illuminate\Support\Facades\Schema::hasTable('roles')) {
                $permMigrationPath = base_path('database/migrations/2026_10_30_230329_create_permission_tables.php');
                if (file_exists($permMigrationPath)) {
                    $permMigration = require $permMigrationPath;
                    $permMigration->up();
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('roles') && \Illuminate\Support\Facades\Schema::hasTable('model_has_roles')) {
                $superRole = \Spatie\Permission\Models\Role::firstOrCreate([
                    'name' => 'super_admin',
                    'guard_name' => 'web',
                ]);
                $hasAnySuperAdmin = \Illuminate\Support\Facades\DB::table('model_has_roles')
                    ->where('role_id', $superRole->id)
                    ->exists();
                if (! $hasAnySuperAdmin) {
                    foreach (\App\Models\User::all() as $u) {
                        $u->assignRole($superRole);
                    }
                    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('users')) {
                @file_put_contents($bootFlagPath, now()->toDateTimeString());
            }
        } catch (\Throwable $e) {
            // Ignore during CLI/bootstrap if DB is not ready
        }
    }

    /**
     * Production runtime hardening: HTTPS reverse-proxy safety, slow-query logging,
     * and optional dev-time N+1 detection.
     */
    protected function configureProductionHardening(): void
    {
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        if (! $this->app->isProduction() && (bool) env('APP_PREVENT_LAZY_LOADING', false)) {
            Model::preventLazyLoading(true);
        }

        // Catat query SQL lambat (> 1500ms) di production agar bottleneck baru cepat terdeteksi
        if ($this->app->isProduction() && ! $this->app->runningInConsole()) {
            DB::listen(function ($query): void {
                if (($query->time ?? 0) >= 1500) {
                    Log::warning('Slow SQL query detected', [
                        'time_ms' => round((float) $query->time, 2),
                        'sql'     => $query->sql,
                        'url'     => request()?->fullUrl(),
                    ]);
                }
            });
        }
    }

    /**
     * Event-driven cache invalidation for navigation badges, master data, dashboards,
     * widgets, ESS overview, and Filament Shield roles/permissions.
     */
    protected function registerCacheInvalidationHooks(): void
    {
        $bind = static function (string $modelClass, callable $callback): void {
            if (! class_exists($modelClass)) {
                return;
            }
            $modelClass::saved($callback);
            $modelClass::deleted($callback);
        };

        // Master Data
        $bind(\App\Models\MasterCOA::class, function (): void {
            \App\Support\AppCache::forgetMasterCoa();
            \App\Support\AppCache::forgetWidgets();
        });
        $bind(\App\Models\MasterSupplier::class, fn () => \App\Support\AppCache::forgetMasterSuppliers());
        $bind(\App\Models\HrPayrollSetting::class, fn () => \App\Support\AppCache::forgetHrPayrollSetting());

        // Navigation Badges
        $bind(\App\Models\IMRPrinting::class, function (): void {
            \App\Support\AppCache::forgetImrBadges();
            \App\Support\AppCache::forgetRoleDashboards();
        });
        $bind(\App\Models\NpbRequest::class, function (): void {
            \App\Support\AppCache::forgetNpbBadge();
            \App\Support\AppCache::forgetRoleDashboards();
        });
        $bind(\App\Models\OperasionalPay::class, function (): void {
            \App\Support\AppCache::forgetOperasionalBadge();
            \App\Support\AppCache::forgetWidgets();
            \App\Support\AppCache::forgetRoleDashboards();
        });
        $bind(\App\Models\Gaji::class, function ($model): void {
            \App\Support\AppCache::forgetFinanceHrdBadge();
            \App\Support\AppCache::forgetRoleDashboards();
            \App\Support\AppCache::forgetEmployeeOverview($model->karyawan_id ?? null);
        });

        // HRD Approval & ESS Overview
        foreach ([
            \App\Models\Cuti::class,
            \App\Models\Izin::class,
            \App\Models\Lembur::class,
            \App\Models\PengPinjaman::class,
        ] as $hrdApprovalModel) {
            $bind($hrdApprovalModel, function ($model): void {
                \App\Support\AppCache::forgetHrdApprovalBadge();
                \App\Support\AppCache::forgetRoleDashboards();
                \App\Support\AppCache::forgetEmployeeOverview($model->karyawan_id ?? null);
            });
        }

        foreach ([\App\Models\Absensi::class, \App\Models\PembPinjaman::class] as $essModel) {
            $bind($essModel, function ($model): void {
                \App\Support\AppCache::forgetEmployeeOverview($model->karyawan_id ?? null);
            });
        }

        // Dashboard Widgets & Role KPI Cache (O(1) version bump on transaction write)
        foreach ([
            \App\Models\Invoice::class,
            \App\Models\InvPayment::class,
            \App\Models\PoBilling::class,
            \App\Models\PoBillPay::class,
            \App\Models\TransKas::class,
            \App\Models\TransKasBank::class,
            \App\Models\SalesOrder::class,
            \App\Models\PurchaseOrder::class,
            \App\Models\PurchaseRequest::class,
            \App\Models\PenerimaanBarang::class,
            \App\Models\MasterSpk::class,
            \App\Models\PracetakProcess::class,
            \App\Models\PracetakMaterialStock::class,
        ] as $widgetSourceModel) {
            $bind($widgetSourceModel, function (): void {
                \App\Support\AppCache::forgetWidgets();
                \App\Support\AppCache::forgetRoleDashboards();
            });
        }

        // Roles & Filament Shield Permissions
        $bind(\Spatie\Permission\Models\Role::class, fn () => \App\Support\AppCache::forgetPermissions());
        $bind(\Spatie\Permission\Models\Permission::class, fn () => \App\Support\AppCache::forgetPermissions());
    }
}