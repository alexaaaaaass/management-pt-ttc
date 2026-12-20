<?php

namespace App\Support;

use App\Models\Cuti;
use App\Models\Gaji;
use App\Models\HrPayrollSetting;
use App\Models\IMRPrinting;
use App\Models\Izin;
use App\Models\Lembur;
use App\Models\MasterCOA;
use App\Models\MasterSupplier;
use App\Models\NpbRequest;
use App\Models\OperasionalPay;
use App\Models\PengPinjaman;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Centralized Cache-Aside Layer for TTC ERP.
 *
 * Works seamlessly on both local development (`file` / `array`)
 * and VPS production (`redis`) without code changes.
 * Every cached entry is paired with automatic Eloquent model invalidation
 * registered in AppServiceProvider::registerCacheInvalidationHooks().
 */
class AppCache
{
    public const TTL_BADGE = 60;       // 60 seconds (plus instant auto-invalidation on write)
    public const TTL_WIDGET = 180;     // 3 minutes for heavy dashboard/chart aggregations (plus auto-invalidation)
    public const TTL_MASTER = 3600;    // 1 hour (plus instant auto-invalidation on write)
    public const TTL_SCHEMA = 3600;    // 1 hour for Schema::hasTable / hasColumn metadata

    public const KEY_WIDGET_VERSION = 'ttc:widget:version';
    public const KEY_DASHBOARD_VERSION = 'ttc:dash:version';

    public const KEY_BADGE_ISSUE_MATERIALS = 'ttc:badge:issue_materials';
    public const KEY_BADGE_NPB_PENDING = 'ttc:badge:npb_pending';
    public const KEY_BADGE_OPERASIONAL_PENDING = 'ttc:badge:operasional_pending';
    public const KEY_BADGE_PRACETAK_PLATE = 'ttc:badge:pracetak_plate_pending';
    public const KEY_BADGE_FINANCE_HRD_UNPAID = 'ttc:badge:finance_hrd_unpaid';
    public const KEY_BADGE_HRD_APPROVAL = 'ttc:badge:hrd_approval_pending';
    public const KEY_BADGE_ROLES_COUNT = 'ttc:badge:roles_count';

    public const KEY_MASTER_HR_PAYROLL_SETTING = 'ttc:master:hr_payroll_setting';
    public const KEY_MASTER_COA_ALL = 'ttc:master:coa_all_options';
    public const KEY_MASTER_COA_CASH_BANK = 'ttc:master:coa_cash_bank_options';
    public const KEY_MASTER_COA_PAYMENT_SOURCE = 'ttc:master:coa_payment_source_options';
    public const KEY_MASTER_SUPPLIERS = 'ttc:master:supplier_options';
    public const KEY_MASTER_PURCHASING_SUPPLIERS = 'ttc:master:purchasing_supplier_options';
    public const KEY_MASTER_FINANCE_VENDORS = 'ttc:master:finance_vendor_options';
    public const KEY_MASTER_SUBCOUNT_VENDORS = 'ttc:master:subcount_vendor_options';

    /**
     * In-request static memoization to avoid repeated Redis/file reads within the same PHP request.
     *
     * @var array<string, mixed>
     */
    protected static array $memo = [];

    protected static function remember(string $key, int $ttl, callable $resolver): mixed
    {
        if (array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }

        $value = Cache::remember($key, $ttl, $resolver);
        self::$memo[$key] = $value;

        return $value;
    }

    public static function forget(string ...$keys): void
    {
        foreach ($keys as $key) {
            unset(self::$memo[$key]);
            Cache::forget($key);
        }
    }

    public static function clearRequestMemo(): void
    {
        self::$memo = [];
    }

    // =========================================================================
    // SCHEMA METADATA CACHE (Eliminates repetitive INFORMATION_SCHEMA queries)
    // =========================================================================

    public static function hasTable(string $table): bool
    {
        return (bool) self::remember(
            "ttc:schema:table:{$table}",
            self::TTL_SCHEMA,
            fn () => Schema::hasTable($table)
        );
    }

    public static function hasColumn(string $table, string $column): bool
    {
        return (bool) self::remember(
            "ttc:schema:col:{$table}:{$column}",
            self::TTL_SCHEMA,
            fn () => Schema::hasTable($table) && Schema::hasColumn($table, $column)
        );
    }

    // =========================================================================
    // VERSIONED WIDGET & DASHBOARD CACHE (O(1) instant busting across Redis/File)
    // =========================================================================

    public static function widgetCacheVersion(): int
    {
        return (int) self::remember(
            self::KEY_WIDGET_VERSION,
            86400,
            fn () => 1
        );
    }

    public static function rememberWidget(string $slug, callable $resolver, int $ttl = self::TTL_WIDGET): mixed
    {
        $ver = self::widgetCacheVersion();

        return self::remember("ttc:widget:v{$ver}:{$slug}", $ttl, $resolver);
    }

    public static function forgetWidgets(): void
    {
        $next = self::widgetCacheVersion() + 1;
        Cache::put(self::KEY_WIDGET_VERSION, $next, 86400);
        self::$memo[self::KEY_WIDGET_VERSION] = $next;
    }

    public static function dashboardCacheVersion(): int
    {
        return (int) self::remember(
            self::KEY_DASHBOARD_VERSION,
            86400,
            fn () => 1
        );
    }

    public static function rememberRoleDashboard(string $role, callable $resolver, int $ttl = 90): mixed
    {
        $ver = self::dashboardCacheVersion();

        return self::remember("ttc:dash:v{$ver}:role:{$role}", $ttl, $resolver);
    }

    public static function forgetRoleDashboards(): void
    {
        $next = self::dashboardCacheVersion() + 1;
        Cache::put(self::KEY_DASHBOARD_VERSION, $next, 86400);
        self::$memo[self::KEY_DASHBOARD_VERSION] = $next;
    }

    public static function rememberEmployeeOverview(int $karyawanId, callable $resolver, int $ttl = 60): mixed
    {
        return self::remember("ttc:ess:overview:{$karyawanId}", $ttl, $resolver);
    }

    public static function forgetEmployeeOverview(?int $karyawanId): void
    {
        if ($karyawanId) {
            self::forget("ttc:ess:overview:{$karyawanId}");
        }
    }

    // =========================================================================
    // NAVIGATION BADGES (60s TTL + Event-Driven Auto-Invalidation)
    // =========================================================================

    public static function badgeIssueMaterials(): int
    {
        return (int) self::remember(
            self::KEY_BADGE_ISSUE_MATERIALS,
            self::TTL_BADGE,
            fn () => IMRPrinting::whereIn('status', [
                'Approved',
                'Partial',
                'Partial Issued',
            ])->count()
        );
    }

    public static function badgeNpbPending(): int
    {
        return (int) self::remember(
            self::KEY_BADGE_NPB_PENDING,
            self::TTL_BADGE,
            fn () => NpbRequest::whereIn('status', [
                'DRAFT',
                'SUBMITTED',
                'REVIEWED',
            ])->count()
        );
    }

    public static function badgeNpbApprovalPending(): int
    {
        return self::badgeNpbPending();
    }

    public static function badgeOperasionalPending(): int
    {
        return (int) self::remember(
            self::KEY_BADGE_OPERASIONAL_PENDING,
            self::TTL_BADGE,
            fn () => OperasionalPay::pendingApproval()->count()
        );
    }

    public static function badgePracetakPlatePending(): int
    {
        return (int) self::remember(
            self::KEY_BADGE_PRACETAK_PLATE,
            self::TTL_BADGE,
            fn () => IMRPrinting::query()
                ->whereNotNull('plate_archive_id')
                ->where('request_plate', true)
                ->where('plate_approved', true)
                ->whereNull('plate_issued_at')
                ->whereIn('status', ['Approved', 'Partial', 'Partial Issued'])
                ->count()
        );
    }

    public static function badgeFinanceHrdUnpaid(): int
    {
        return (int) self::remember(
            self::KEY_BADGE_FINANCE_HRD_UNPAID,
            self::TTL_BADGE,
            fn () => Gaji::whereIn('status', ['Draft', 'Approved'])->count()
        );
    }

    public static function badgeHrdApprovalPending(): int
    {
        return (int) self::remember(
            self::KEY_BADGE_HRD_APPROVAL,
            self::TTL_BADGE,
            fn () => Cuti::where('status', 'Pending')->count()
                + Izin::where('status', 'Pending')->count()
                + Lembur::where('status', 'Pending')->count()
                + PengPinjaman::where('status', 'Pending')->count()
        );
    }

    public static function badgeRolesCount(): int
    {
        return (int) self::remember(
            self::KEY_BADGE_ROLES_COUNT,
            self::TTL_BADGE,
            fn () => Role::query()->count()
        );
    }

    // =========================================================================
    // MASTER DATA (1 Hour TTL + Event-Driven Auto-Invalidation)
    // =========================================================================

    public static function hrPayrollSetting(): HrPayrollSetting
    {
        /** @var HrPayrollSetting $setting */
        $setting = self::remember(
            self::KEY_MASTER_HR_PAYROLL_SETTING,
            self::TTL_MASTER,
            fn () => HrPayrollSetting::fetchOrCreateCurrent()
        );

        return $setting;
    }

    /**
     * @return array<int, string>
     */
    public static function coaAllOptions(): array
    {
        return self::remember(
            self::KEY_MASTER_COA_ALL,
            self::TTL_MASTER,
            fn () => MasterCOA::query()
                ->where('status', 'aktif')
                ->where(function ($p) {
                    $p->where('posting', 'Yes')->orWhereNull('posting')->orWhere('posting', '');
                })
                ->orderBy('kode_akun')
                ->get(['id', 'kode_akun', 'nama_akun'])
                ->mapWithKeys(fn ($c) => [$c->id => trim((string) $c->kode_akun) . ' - ' . $c->nama_akun])
                ->toArray()
        );
    }

    /**
     * @return array<int, string>
     */
    public static function coaCashBankOptions(): array
    {
        return self::remember(
            self::KEY_MASTER_COA_CASH_BANK,
            self::TTL_MASTER,
            fn () => MasterCOA::query()
                ->where('status', 'aktif')
                ->where(function ($p) {
                    $p->where('posting', 'Yes')->orWhereNull('posting')->orWhere('posting', '');
                })
                ->where(function ($q) {
                    $q->where('kode_akun', 'like', '101.0%')
                        ->orWhere('kode_akun', 'like', '101.1%')
                        ->orWhere('kode_akun', 'like', '111%')
                        ->orWhere('nama_akun', 'like', '%KAS%')
                        ->orWhere('nama_akun', 'like', '%BANK%')
                        ->orWhere('account_class', 'like', '%Bank%')
                        ->orWhere('account_class', 'like', '%Cash%');
                })
                ->orderBy('kode_akun')
                ->get(['id', 'kode_akun', 'nama_akun'])
                ->mapWithKeys(fn ($c) => [$c->id => trim((string) $c->kode_akun) . ' - ' . $c->nama_akun])
                ->toArray()
        );
    }

    /**
     * @return array<int, string>
     */
    public static function coaPaymentSourceOptions(): array
    {
        return self::remember(
            self::KEY_MASTER_COA_PAYMENT_SOURCE,
            self::TTL_MASTER,
            fn () => MasterCOA::query()
                ->where('status', 'aktif')
                ->where(function ($p) {
                    $p->where('posting', 'Yes')->orWhereNull('posting')->orWhere('posting', '');
                })
                ->where(function ($q) {
                    $q->where('kode_akun', 'like', '101.0%')
                        ->orWhere('kode_akun', 'like', '101.1%')
                        ->orWhere('kode_akun', '201.105')
                        ->orWhere('kode_akun', 'like', '201%')
                        ->orWhere('kode_akun', 'like', '111%')
                        ->orWhere('kode_akun', 'like', '214%')
                        ->orWhere('nama_akun', 'like', '%KAS%')
                        ->orWhere('nama_akun', 'like', '%BANK%')
                        ->orWhere('nama_akun', 'like', '%INDIGAMA%')
                        ->orWhere('account_class', 'like', '%Bank%')
                        ->orWhere('account_class', 'like', '%Cash%');
                })
                ->orderBy('kode_akun')
                ->get(['id', 'kode_akun', 'nama_akun'])
                ->mapWithKeys(fn ($c) => [$c->id => trim((string) $c->kode_akun) . ' - ' . $c->nama_akun])
                ->toArray()
        );
    }

    /**
     * @return array<int, string>
     */
    public static function supplierOptions(): array
    {
        return self::remember(
            self::KEY_MASTER_SUPPLIERS,
            self::TTL_MASTER,
            fn () => MasterSupplier::query()
                ->active()
                ->orderBy('nama_supplier')
                ->pluck('nama_supplier', 'id')
                ->all()
        );
    }

    /**
     * Supplier untuk Purchasing (prioritas MATERIAL & HYBRID di atas).
     *
     * @return array<int, string>
     */
    public static function purchasingSupplierOptions(): array
    {
        return self::remember(
            self::KEY_MASTER_PURCHASING_SUPPLIERS,
            self::TTL_MASTER,
            fn () => MasterSupplier::query()
                ->active()
                ->orderByRaw("CASE kategori_vendor WHEN 'MATERIAL' THEN 0 WHEN 'HYBRID' THEN 1 WHEN 'SUBCOUNT' THEN 2 ELSE 3 END")
                ->orderBy('nama_supplier')
                ->get(['id', 'nama_supplier', 'kategori_vendor', 'jenis_supplier'])
                ->mapWithKeys(fn (MasterSupplier $s): array => [$s->id => $s->display_label])
                ->all()
        );
    }

    /**
     * Vendor untuk modul Finance (prioritas JASA & HYBRID di atas).
     *
     * @return array<int, string>
     */
    public static function financeVendorOptions(): array
    {
        return self::remember(
            self::KEY_MASTER_FINANCE_VENDORS,
            self::TTL_MASTER,
            fn () => MasterSupplier::query()
                ->active()
                ->orderByRaw("CASE kategori_vendor WHEN 'JASA' THEN 0 WHEN 'HYBRID' THEN 1 WHEN 'SUBCOUNT' THEN 2 ELSE 3 END")
                ->orderBy('nama_supplier')
                ->get(['id', 'nama_supplier', 'kategori_vendor', 'jenis_supplier'])
                ->mapWithKeys(fn (MasterSupplier $s): array => [$s->id => $s->display_label])
                ->all()
        );
    }

    /**
     * Vendor untuk modul Subcount (prioritas SUBCOUNT, HYBRID, lalu JASA).
     *
     * @return array<int, string>
     */
    public static function subcountVendorOptions(): array
    {
        return self::remember(
            self::KEY_MASTER_SUBCOUNT_VENDORS,
            self::TTL_MASTER,
            fn () => MasterSupplier::query()
                ->active()
                ->orderByRaw("CASE kategori_vendor WHEN 'SUBCOUNT' THEN 0 WHEN 'HYBRID' THEN 1 WHEN 'JASA' THEN 2 ELSE 3 END")
                ->orderBy('nama_supplier')
                ->get(['id', 'nama_supplier', 'kategori_vendor', 'jenis_supplier'])
                ->mapWithKeys(fn (MasterSupplier $s): array => [$s->id => $s->display_label])
                ->all()
        );
    }

    // =========================================================================
    // INVALIDATION & WARMUP HELPERS
    // =========================================================================

    public static function forgetImrBadges(): void
    {
        self::forget(
            self::KEY_BADGE_ISSUE_MATERIALS,
            self::KEY_BADGE_PRACETAK_PLATE
        );
    }

    public static function forgetNpbBadge(): void
    {
        self::forget(self::KEY_BADGE_NPB_PENDING);
    }

    public static function forgetFinanceHrdBadge(): void
    {
        self::forget(self::KEY_BADGE_FINANCE_HRD_UNPAID);
    }

    public static function forgetHrdApprovalBadge(): void
    {
        self::forget(self::KEY_BADGE_HRD_APPROVAL);
    }

    public static function forgetOperasionalBadge(): void
    {
        self::forget(self::KEY_BADGE_OPERASIONAL_PENDING);
    }

    public static function forgetHrPayrollSetting(): void
    {
        self::forget(self::KEY_MASTER_HR_PAYROLL_SETTING);
    }

    public static function forgetMasterCoa(): void
    {
        self::forget(
            self::KEY_MASTER_COA_ALL,
            self::KEY_MASTER_COA_CASH_BANK,
            self::KEY_MASTER_COA_PAYMENT_SOURCE
        );
    }

    public static function forgetMasterSuppliers(): void
    {
        self::forget(
            self::KEY_MASTER_SUPPLIERS,
            self::KEY_MASTER_PURCHASING_SUPPLIERS,
            self::KEY_MASTER_FINANCE_VENDORS,
            self::KEY_MASTER_SUBCOUNT_VENDORS
        );
    }

    public static function forgetPermissions(): void
    {
        self::forget(self::KEY_BADGE_ROLES_COUNT);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public static function flushAll(): void
    {
        self::forgetImrBadges();
        self::forgetNpbBadge();
        self::forgetOperasionalBadge();
        self::forgetFinanceHrdBadge();
        self::forgetHrdApprovalBadge();
        self::forgetHrPayrollSetting();
        self::forgetMasterCoa();
        self::forgetMasterSuppliers();
        self::forgetPermissions();
        self::forgetWidgets();
        self::forgetRoleDashboards();
        self::clearRequestMemo();
    }

    /**
     * Pre-warm all caches (ideal to run on VPS deploy right after `php artisan optimize`).
     *
     * @return array<string, int>
     */
    public static function warmupAll(): array
    {
        self::clearRequestMemo();

        $stats = [
            'badge_issue_materials'    => self::badgeIssueMaterials(),
            'badge_npb_pending'        => self::badgeNpbPending(),
            'badge_operasional_pending'=> self::badgeOperasionalPending(),
            'badge_pracetak_plate'     => self::badgePracetakPlatePending(),
            'badge_finance_hrd_unpaid' => self::badgeFinanceHrdUnpaid(),
            'badge_hrd_approval'       => self::badgeHrdApprovalPending(),
            'badge_roles_count'        => self::badgeRolesCount(),
            'master_coa_all'           => count(self::coaAllOptions()),
            'master_coa_cash_bank'     => count(self::coaCashBankOptions()),
            'master_coa_payment_src'   => count(self::coaPaymentSourceOptions()),
            'master_suppliers'         => count(self::supplierOptions()),
            'master_subcount_vendors'  => count(self::subcountVendorOptions()),
            'hr_payroll_setting_id'    => (int) self::hrPayrollSetting()->id,
        ];

        // Pre-warm Spatie / Filament Shield permission cache
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $stats['shield_permissions'] = $registrar->getPermissions()->count();

        return $stats;
    }
}
