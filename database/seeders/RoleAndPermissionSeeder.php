<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Seeder mandiri (self-contained) untuk seluruh Permission & 13 Role ERP PT TTC.
     * Aman dijalankan pada database baru (`migrate:fresh --seed`) maupun existing
     * tanpa wajib menjalankan `shield:generate` terlebih dahulu.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $allRead = ['view', 'view_any'];
        $cru = ['view', 'view_any', 'create', 'update'];
        $crud = ['view', 'view_any', 'create', 'update', 'delete', 'delete_any'];
        $coaCrudWithTrash = ['view', 'view_any', 'create', 'update', 'delete', 'delete_any', 'restore', 'restore_any', 'force_delete', 'force_delete_any'];

        // 1. Pastikan seluruh permission halaman, widget & approval digital selalu tersedia
        $allPagePermissions = [
            'page_PortalKaryawanPage',
            'page_MySignaturePage',
            'page_HrdDashboardPage',
            'page_HrdApprovalPage',
            'page_HrPayrollSettingPage',
            'page_RekapAbsensiBulanan',
            'page_RekapCutiTahunan',
            'page_FinanceHrdSyncPage',
            'page_LaporanLabaRugi',
            'page_LaporanLabaRugiMesin',
            'page_LaporanNeraca',
            'page_LaporanHutangPiutang',
            'page_SalesCommissionPage',
            'page_LaporanProduksiHarianPage',
        ];

        $allApprovalPermissions = \App\Services\Signature\DigitalSignatureService::PERMISSIONS;

        $allWidgetPermissions = [
            'widget_OrderOperationsOverview',
            'widget_ProductionMonitoringWidget',
            'widget_StatistikPembelianChart',
            'widget_StatistikPenjualanChart',
        ];

        foreach (array_merge($allPagePermissions, $allWidgetPermissions, $allApprovalPermissions) as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }

        // Permission manajemen akses (untuk super_admin)
        foreach (['user', 'role'] as $sysEntity) {
            foreach ($crud as $action) {
                Permission::firstOrCreate(['name' => "{$action}_{$sysEntity}", 'guard_name' => 'web']);
            }
        }

        // 2. Definisi Resource Permissions per Role
        $roleResourceMap = [
            // Base role untuk SEMUA pegawai (Employee Self-Service, strict own data via PortalKaryawanPage)
            'karyawan' => [
                'pengajuan::operasional' => $crud,
            ],

            'marketing' => [
                'pengajuan::operasional' => $crud,
                'customer'            => $cru,
                'approval::form'      => $crud,
                'order::confirmation' => $crud,
                'sales::order'        => $cru,
                'surat::jalan'        => $allRead,
                'blokir'              => $allRead,
            ],

            'purchasing' => [
                'pengajuan::operasional' => $crud,
                'purchase::request'  => $crud,
                'purchase::order'    => $crud,
                'report::po::vs::pb' => $allRead,
                'master::supplier'   => $cru,
                'master::item'       => $cru,
                'category::item'     => $cru,
                'type::item'         => $cru,
                'master::satuan'     => $cru,
                'master::konversi'   => $cru,
                'external::return'   => $cru,
                'penerimaan::barang' => $allRead,
            ],

            'ppic' => [
                'pengajuan::operasional'   => $crud,
                'surat::perintah::kerja'   => $crud,
                'finish::good::item'       => $crud,
                'finish::good::stock'      => $allRead,
                'master::proses::produksi' => $cru,
                'subcount::out'            => $crud,
                'subcount::in'             => $crud,
                'master::supplier'         => $allRead,
                'i::m::r::printing'        => $cru,
                'i::m::r::die::making'     => $cru,
                'imr::finish'              => $cru,
                'sales::order'             => $allRead,
                'approval::form'           => $allRead,
                'order::confirmation'      => $allRead,
                'material::stock'          => $allRead,
                'report::produksi'         => $allRead,
            ],

            'pracetak' => [
                'pengajuan::operasional'       => $crud,
                'pracetak::process'            => $cru,
                'pracetak::penerimaan'         => $cru,
                'pracetak::material::stock'    => $allRead,
                'pracetak::material::movement' => $allRead,
                'pracetak::plate::archive'     => $cru,
                'master::material::plate'      => $cru,
                'mesin::pra::cetak'            => $cru,
                'operator::pra::cetak'         => $cru,
                'surat::perintah::kerja'       => $allRead,
                'error::production'            => $cru,
            ],

            'printing' => [
                'pengajuan::operasional' => $crud,
                'printing'               => $cru,
                'master::printing'       => $cru,
                'master::operator'       => $cru,
                'i::m::r::printing'      => $cru,
                'error::production'      => $cru,
                'surat::perintah::kerja' => $allRead,
                'report::produksi'       => $allRead,
            ],

            'die_making' => [
                'pengajuan::operasional' => $crud,
                'die::making'            => $cru,
                'i::m::r::die::making'   => $cru,
                'mesin::die::making'     => $cru,
                'operator::diemaking'    => $cru,
                'error::production'      => $cru,
                'surat::perintah::kerja' => $allRead,
            ],

            'finishing' => [
                'pengajuan::operasional' => $crud,
                'master::finishing'      => $cru,
                'imr::finish'            => $cru,
                'mesin::finis'           => $cru,
                'operator::finishing'    => $cru,
                'packaging'              => $cru,
                'error::production'      => $cru,
                'surat::perintah::kerja' => $allRead,
            ],

            'warehouse' => [
                'pengajuan::operasional' => $crud,
                'material::stock'      => $cru,
                'material::ledger'     => $allRead,
                'penerimaan::barang'   => $cru,
                'issue::material'      => $cru,
                'finish::good::item'   => $allRead,
                'finish::good::stock'  => $cru,
                'finish::good::ledger' => $allRead,
                'internalreturn'       => $cru,
                'surat::jalan'         => $cru,
                'berita::acara'        => $cru,
                'purchase::order'      => $allRead,
                'sales::order'         => $allRead,
            ],

            'finance' => [
                'invoice'               => $crud,
                'inv::payment'          => $crud,
                'payment::entry::good'  => $crud,
                'trans::faktur'         => $crud,
                'po::billing'           => $crud,
                'po::bill::pay'         => $crud,
                'npb::request'          => $crud,
                'npb::approval'         => $crud,
                'npb::settlement'       => $crud,
                'trans::kas'            => $crud,
                'trans::kas::bank'      => $crud,
                'operasional::pay'      => $crud,
                'pengajuan::operasional'=> $crud,
                'jurnal::memorial'      => $crud,
                'coa::ledger'           => $allRead,
                'master::c::o::a'       => $coaCrudWithTrash,
                'master::supplier'      => $cru,
                'coa::class'            => $cru,
                'metode::bayar'         => $cru,
                'report::finace'        => $allRead,
                'report::po::vs::pb'    => $allRead,
                'gaji'                  => $allRead,
                'payroll::borongan'     => $allRead,
                'peng::pinjaman'        => $allRead,
                'pemb::pinjaman'        => $allRead,
            ],

            'hrd' => [
                'pengajuan::operasional' => $crud,
                'karyawan'           => $crud,
                'master::departemen' => $cru,
                'hr::shift'          => $cru,
                'hari::libur'        => $cru,
                'absensi'            => $crud,
                'cuti'               => $crud,
                'izin'               => $crud,
                'lembur'             => $crud,
                'gaji'               => $crud,
                'payroll::borongan'  => $crud,
                'bonus::karyawan'    => $crud,
                'pot::tunjangan'     => $crud,
                'peng::pinjaman'     => $crud,
                'pemb::pinjaman'     => $crud,
                'npb::request'       => $cru,
                'npb::settlement'    => $cru,
            ],
        ];

        // 3. Definisi Page & Approval Permissions per Role
        $rolePageMap = [
            'karyawan'   => ['page_PortalKaryawanPage', 'page_MySignaturePage'],
            'marketing'  => ['page_PortalKaryawanPage', 'page_MySignaturePage', 'page_SalesCommissionPage', 'approve_approval::form'],
            'purchasing' => ['page_PortalKaryawanPage', 'page_MySignaturePage', 'approve_purchase::request', 'approve_purchase::order'],
            'ppic'       => ['page_PortalKaryawanPage', 'page_MySignaturePage', 'page_LaporanProduksiHarianPage', 'approve_approval::form'],
            'pracetak'   => ['page_PortalKaryawanPage', 'page_MySignaturePage'],
            'printing'   => ['page_PortalKaryawanPage', 'page_MySignaturePage', 'page_LaporanProduksiHarianPage'],
            'die_making' => ['page_PortalKaryawanPage', 'page_MySignaturePage', 'page_LaporanProduksiHarianPage'],
            'finishing'  => ['page_PortalKaryawanPage', 'page_MySignaturePage', 'page_LaporanProduksiHarianPage'],
            'warehouse'  => ['page_PortalKaryawanPage', 'page_MySignaturePage'],
            'finance'    => [
                'page_PortalKaryawanPage',
                'page_MySignaturePage',
                'page_LaporanLabaRugi',
                'page_LaporanLabaRugiMesin',
                'page_LaporanNeraca',
                'page_LaporanHutangPiutang',
                'page_FinanceHrdSyncPage',
                'page_SalesCommissionPage',
                'approve_npb::request',
                'approve_npb::settlement',
            ],
            'hrd' => [
                'page_PortalKaryawanPage',
                'page_MySignaturePage',
                'page_HrdDashboardPage',
                'page_HrdApprovalPage',
                'page_HrPayrollSettingPage',
                'page_RekapAbsensiBulanan',
                'page_RekapCutiTahunan',
                'page_FinanceHrdSyncPage',
            ],
        ];

        foreach ($roleResourceMap as $roleName => $entities) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $grantedIds = [];

            foreach ($entities as $entity => $actions) {
                foreach ($actions as $action) {
                    $perm = Permission::firstOrCreate([
                        'name'       => "{$action}_{$entity}",
                        'guard_name' => 'web',
                    ]);
                    $grantedIds[] = $perm->id;
                }
            }

            foreach ($rolePageMap[$roleName] ?? [] as $pagePermName) {
                $perm = Permission::firstOrCreate([
                    'name'       => $pagePermName,
                    'guard_name' => 'web',
                ]);
                $grantedIds[] = $perm->id;
            }

            $role->syncPermissions(array_values(array_unique($grantedIds)));
        }

        // 4. Role `direktur`: Read-Only semua resource + semua halaman & widget monitoring + seluruh hak approval dokumen
        $direktur = Role::firstOrCreate(['name' => 'direktur', 'guard_name' => 'web']);
        $direkturPermIds = Permission::where('guard_name', 'web')
            ->where(function ($q) {
                $q->where('name', 'like', 'view_%')
                    ->orWhere('name', 'like', 'page_%')
                    ->orWhere('name', 'like', 'widget_%')
                    ->orWhere('name', 'like', 'approve_%');
            })
            ->where('name', 'not like', '%_role')
            ->pluck('id')
            ->all();
        $direktur->syncPermissions($direkturPermIds);

        // 5. Role `super_admin`: Pastikan memiliki seluruh permission yang terdaftar
        $superAdmin = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $superAdmin->syncPermissions(Permission::where('guard_name', 'web')->pluck('id')->all());

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
