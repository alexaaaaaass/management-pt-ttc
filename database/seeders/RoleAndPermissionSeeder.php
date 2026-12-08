<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Daftar lengkap 13 Role ERP PT TTC beserta hak akses resource & custom pages.
     * Menggunakan pola Multi-Role: setiap pegawai mendapat base role `karyawan` (ESS)
     * ditambah role divisi masing-masing jika memiliki akses operasional ERP.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $allRead = ['view', 'view_any'];
        $crud = ['view', 'view_any', 'create', 'update', 'delete', 'delete_any'];
        $cru = ['view', 'view_any', 'create', 'update'];

        // 1. Pastikan role super_admin & karyawan selalu ada
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        // Pastikan permission page ESS tersedia meskipun sebelum shield:generate ulang
        $essPages = [
            'page_PortalKaryawanPage',
        ];
        foreach ($essPages as $pagePerm) {
            Permission::firstOrCreate(['name' => $pagePerm, 'guard_name' => 'web']);
        }

        // Definisi Resource Permissions per Role
        $roleResourceMap = [
            'karyawan' => [
                // Strict Employee Self-Service: semua transaksi pribadi dilakukan melalui PortalKaryawanPage
            ],

            'marketing' => [
                'customer'            => $cru,
                'approval::form'      => $crud,
                'order::confirmation' => $crud,
                'sales::order'        => $cru,
                'surat::jalan'        => $allRead,
                'blokir'              => $allRead,
            ],

            'purchasing' => [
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
                'surat::perintah::kerja'   => $crud,
                'finish::good::item'       => $crud,
                'finish::good::stock'      => $allRead,
                'master::proses::produksi' => $cru,
                'subcount::out'            => $crud,
                'subcount::in'             => $crud,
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
                'printing'               => $cru,
                'master::printing'       => $cru,
                'master::operator'       => $cru,
                'i::m::r::printing'      => $cru,
                'error::production'      => $cru,
                'surat::perintah::kerja' => $allRead,
                'report::produksi'       => $allRead,
            ],

            'die_making' => [
                'die::making'            => $cru,
                'i::m::r::die::making'   => $cru,
                'mesin::die::making'     => $cru,
                'operator::diemaking'    => $cru,
                'error::production'      => $cru,
                'surat::perintah::kerja' => $allRead,
            ],

            'finishing' => [
                'master::finishing'      => $cru,
                'imr::finish'            => $cru,
                'mesin::finis'           => $cru,
                'operator::finishing'    => $cru,
                'packaging'              => $cru,
                'error::production'      => $cru,
                'surat::perintah::kerja' => $allRead,
            ],

            'warehouse' => [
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
                'jurnal::memorial'      => $crud,
                'coa::ledger'           => $allRead,
                'master::c::o::a'       => $cru,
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

        // Definisi Page Permissions per Role
        $rolePageMap = [
            'karyawan'   => ['page_PortalKaryawanPage'],
            'marketing'  => ['page_PortalKaryawanPage', 'page_SalesCommissionPage'],
            'purchasing' => ['page_PortalKaryawanPage'],
            'ppic'       => ['page_PortalKaryawanPage'],
            'pracetak'   => ['page_PortalKaryawanPage'],
            'printing'   => ['page_PortalKaryawanPage'],
            'die_making' => ['page_PortalKaryawanPage'],
            'finishing'  => ['page_PortalKaryawanPage'],
            'warehouse'  => ['page_PortalKaryawanPage'],
            'finance'    => [
                'page_PortalKaryawanPage',
                'page_LaporanLabaRugi',
                'page_LaporanLabaRugiMesin',
                'page_LaporanNeraca',
                'page_LaporanHutangPiutang',
                'page_FinanceHrdSyncPage',
                'page_SalesCommissionPage',
            ],
            'hrd' => [
                'page_PortalKaryawanPage',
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
            $granted = [];

            foreach ($entities as $entity => $actions) {
                foreach ($actions as $action) {
                    $perm = Permission::where('name', "{$action}_{$entity}")
                        ->where('guard_name', 'web')
                        ->first();
                    if ($perm) {
                        $granted[] = $perm->id;
                    }
                }
            }

            foreach ($rolePageMap[$roleName] ?? [] as $pagePermName) {
                $perm = Permission::firstOrCreate(['name' => $pagePermName, 'guard_name' => 'web']);
                $granted[] = $perm->id;
            }

            $role->syncPermissions(array_values(array_unique($granted)));
        }

        // Role `direktur`: Read-Only semua resource + semua halaman laporan & monitoring + ESS
        $direktur = Role::firstOrCreate(['name' => 'direktur', 'guard_name' => 'web']);
        $direkturPermIds = Permission::where('guard_name', 'web')
            ->where(function ($q) {
                $q->where('name', 'like', 'view_%')
                    ->orWhere('name', 'like', 'page_%')
                    ->orWhere('name', 'like', 'widget_%');
            })
            ->where('name', 'not like', '%_role')
            ->pluck('id')
            ->all();
        $direktur->syncPermissions($direkturPermIds);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
