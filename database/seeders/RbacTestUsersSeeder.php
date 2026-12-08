<?php

namespace Database\Seeders;

use App\Models\Cuti;
use App\Models\Gaji;
use App\Models\HrShift;
use App\Models\Karyawan;
use App\Models\MasterDepartemen;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class RbacTestUsersSeeder extends Seeder
{
    public const DEFAULT_PASSWORD = 'password123';

    public function run(): void
    {
        // Pastikan seluruh 13 role sudah tersedia
        $this->call(RoleAndPermissionSeeder::class);

        // Pastikan shift dasar tersedia
        $shiftReguler = HrShift::where('kode', 'NON-SHIFT')->value('id');
        $shiftPagi = HrShift::where('kode', 'SHIFT-1')->value('id') ?? $shiftReguler;
        $shiftSore = HrShift::where('kode', 'SHIFT-2')->value('id') ?? $shiftReguler;

        // Pastikan departemen untuk setiap divisi tersedia
        $deptMap = [
            'MGT'  => MasterDepartemen::firstOrCreate(['kode' => 'DEPT-MGT'], ['nama_departemen' => 'Manajemen'])->id,
            'HRD'  => MasterDepartemen::firstOrCreate(['kode' => 'DEPT-HRD'], ['nama_departemen' => 'HRD & GA'])->id,
            'FIN'  => MasterDepartemen::firstOrCreate(['kode' => 'DEPT-FIN'], ['nama_departemen' => 'Finance & Accounting'])->id,
            'MKT'  => MasterDepartemen::firstOrCreate(['kode' => 'DEPT-MKT'], ['nama_departemen' => 'Marketing & Sales'])->id,
            'PRC'  => MasterDepartemen::firstOrCreate(['kode' => 'DEPT-PRC'], ['nama_departemen' => 'Purchasing'])->id,
            'PPIC' => MasterDepartemen::firstOrCreate(['kode' => 'DEPT-PPIC'], ['nama_departemen' => 'PPIC'])->id,
            'PRCT' => MasterDepartemen::firstOrCreate(['kode' => 'DEPT-PRCT'], ['nama_departemen' => 'Pra Cetak'])->id,
            'PRT'  => MasterDepartemen::firstOrCreate(['kode' => 'PRT'], ['nama_departemen' => 'Printing & Offset'])->id,
            'DIEM' => MasterDepartemen::firstOrCreate(['kode' => 'DIEM'], ['nama_departemen' => 'Die Making'])->id,
            'FNSH' => MasterDepartemen::firstOrCreate(['kode' => 'FNSH'], ['nama_departemen' => 'Finishing'])->id,
            'WH'   => MasterDepartemen::firstOrCreate(['kode' => 'DEPT-WH'], ['nama_departemen' => 'Warehouse & Dispatch'])->id,
        ];

        $accounts = [
            [
                'email'        => 'direktur@ttcgroup.io',
                'name'         => 'Budi Santoso (Direktur)',
                'roles'        => ['direktur', 'karyawan'],
                'existing_nip' => 'KRY001',
                'nip'          => 'KRY001',
                'jabatan'      => 'Direktur Operasional',
                'dept_id'      => $deptMap['MGT'],
                'shift_id'     => $shiftReguler,
                'gaji_pokok'   => 18000000,
                'masa_kontrak' => 'TETAP',
            ],
            [
                'email'        => 'hrd@ttcgroup.io',
                'name'         => 'Siti Aminah (HRD)',
                'roles'        => ['hrd', 'karyawan'],
                'existing_nip' => 'KRY002',
                'nip'          => 'KRY002',
                'jabatan'      => 'Staff HRD & GA',
                'dept_id'      => $deptMap['HRD'],
                'shift_id'     => $shiftReguler,
                'gaji_pokok'   => 6500000,
                'masa_kontrak' => 'TETAP',
            ],
            [
                'email'        => 'finance@ttcgroup.io',
                'name'         => 'Rina Kartika (Finance)',
                'roles'        => ['finance', 'karyawan'],
                'nip'          => 'TTC-FIN01',
                'jabatan'      => 'Staff Finance & Accounting',
                'dept_id'      => $deptMap['FIN'],
                'shift_id'     => $shiftReguler,
                'gaji_pokok'   => 6800000,
                'masa_kontrak' => 'TETAP',
            ],
            [
                'email'        => 'marketing@ttcgroup.io',
                'name'         => 'Andi Pratama (Marketing)',
                'roles'        => ['marketing', 'karyawan'],
                'nip'          => 'TTC-MKT01',
                'jabatan'      => 'Account Executive / Sales',
                'dept_id'      => $deptMap['MKT'],
                'shift_id'     => $shiftReguler,
                'gaji_pokok'   => 6000000,
                'masa_kontrak' => '1_TAHUN',
            ],
            [
                'email'        => 'purchasing@ttcgroup.io',
                'name'         => 'Dewi Lestari (Purchasing)',
                'roles'        => ['purchasing', 'karyawan'],
                'nip'          => 'TTC-PRC01',
                'jabatan'      => 'Staff Purchasing',
                'dept_id'      => $deptMap['PRC'],
                'shift_id'     => $shiftReguler,
                'gaji_pokok'   => 5800000,
                'masa_kontrak' => '1_TAHUN',
            ],
            [
                'email'        => 'ppic@ttcgroup.io',
                'name'         => 'Hendra Wijaya (PPIC)',
                'roles'        => ['ppic', 'karyawan'],
                'nip'          => 'TTC-PPIC01',
                'jabatan'      => 'Staff PPIC & Subcount',
                'dept_id'      => $deptMap['PPIC'],
                'shift_id'     => $shiftReguler,
                'gaji_pokok'   => 6200000,
                'masa_kontrak' => 'TETAP',
            ],
            [
                'email'        => 'pracetak@ttcgroup.io',
                'name'         => 'Fajar Nugroho (Pra Cetak)',
                'roles'        => ['pracetak', 'karyawan'],
                'nip'          => 'TTC-PRCT01',
                'jabatan'      => 'Operator CTP & Pra Cetak',
                'dept_id'      => $deptMap['PRCT'],
                'shift_id'     => $shiftPagi,
                'gaji_pokok'   => 5000000,
                'masa_kontrak' => '1_TAHUN',
            ],
            [
                'email'        => 'printing@ttcgroup.io',
                'name'         => 'Agus Setiawan (Printing)',
                'roles'        => ['printing', 'karyawan'],
                'nip'          => 'TTC-PRT01',
                'jabatan'      => 'Operator Mesin Printing',
                'dept_id'      => $deptMap['PRT'],
                'shift_id'     => $shiftPagi,
                'gaji_pokok'   => 5200000,
                'masa_kontrak' => '1_TAHUN',
            ],
            [
                'email'        => 'diemaking@ttcgroup.io',
                'name'         => 'Slamet Raharjo (Die Making)',
                'roles'        => ['die_making', 'karyawan'],
                'nip'          => 'TTC-DM01',
                'jabatan'      => 'Operator Die Making / Pond',
                'dept_id'      => $deptMap['DIEM'],
                'shift_id'     => $shiftSore,
                'gaji_pokok'   => 4900000,
                'masa_kontrak' => '6_BULAN',
            ],
            [
                'email'        => 'finishing@ttcgroup.io',
                'name'         => 'Taufik Hidayat (Finishing)',
                'roles'        => ['finishing', 'karyawan'],
                'nip'          => 'TTC-FINSH01',
                'jabatan'      => 'Operator Finishing & Packaging',
                'dept_id'      => $deptMap['FNSH'],
                'shift_id'     => $shiftPagi,
                'gaji_pokok'   => 4800000,
                'masa_kontrak' => '6_BULAN',
            ],
            [
                'email'        => 'warehouse@ttcgroup.io',
                'name'         => 'Eko Prasetyo (Warehouse)',
                'roles'        => ['warehouse', 'karyawan'],
                'nip'          => 'TTC-WH01',
                'jabatan'      => 'Admin Gudang & Dispatch',
                'dept_id'      => $deptMap['WH'],
                'shift_id'     => $shiftReguler,
                'gaji_pokok'   => 5100000,
                'masa_kontrak' => '1_TAHUN',
            ],
            [
                'email'        => 'karyawan@ttcgroup.io',
                'name'         => 'Dian Saputra (Karyawan ESS)',
                'roles'        => ['karyawan'],
                'nip'          => 'TTC-EMP01',
                'jabatan'      => 'Helper Produksi',
                'dept_id'      => $deptMap['PRT'],
                'shift_id'     => $shiftPagi,
                'gaji_pokok'   => 4200000,
                'masa_kontrak' => '6_BULAN',
            ],
        ];

        $essKaryawan = null;

        foreach ($accounts as $acc) {
            $user = User::updateOrCreate(
                ['email' => $acc['email']],
                [
                    'name'     => $acc['name'],
                    'password' => Hash::make(self::DEFAULT_PASSWORD),
                ]
            );

            foreach ($acc['roles'] as $r) {
                Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
            }
            $user->syncRoles($acc['roles']);

            $existingKaryawan = ! empty($acc['existing_nip'])
                ? Karyawan::where('nip', $acc['existing_nip'])->first()
                : Karyawan::where('nip', $acc['nip'])->first();

            if ($existingKaryawan) {
                $existingKaryawan->update([
                    'user_id'  => $user->id,
                    'shift_id' => $existingKaryawan->shift_id ?: $acc['shift_id'],
                ]);
                $karyawan = $existingKaryawan;
            } else {
                $karyawan = Karyawan::create([
                    'user_id'               => $user->id,
                    'nama'                  => preg_replace('/\s*\([^)]+\)$/', '', $acc['name']),
                    'nip'                   => $acc['nip'],
                    'departemen_id'         => $acc['dept_id'],
                    'shift_id'              => $acc['shift_id'],
                    'jabatan'               => $acc['jabatan'],
                    'kantor'                => 'Singosari - Malang',
                    'tanggal_masuk_kerja'   => now()->subMonths(6)->toDateString(),
                    'masa_kontrak'          => $acc['masa_kontrak'],
                    'tanggal_mulai_kontrak' => now()->subMonths(5)->toDateString(),
                    'tangal_akhir_kontrak'  => $acc['masa_kontrak'] === 'TETAP' ? null : now()->addDays(25)->toDateString(),
                    'status_pegawai'        => 'Aktif',
                    'tipe_gaji'             => 'Bulanan',
                    'gaji_pokok'            => $acc['gaji_pokok'],
                ]);
            }

            if ($acc['email'] === 'karyawan@ttcgroup.io') {
                $essKaryawan = $karyawan;
            }
        }

        // Seed 1 sample Paid Slip Gaji & 1 sample Pending Cuti untuk `karyawan@ttcgroup.io`
        // supaya Dashboard ESS & halaman Approval HRD langsung terisi saat dites!
        if ($essKaryawan) {
            $lastPeriode = now()->subMonth()->format('Y-m');
            Gaji::firstOrCreate(
                [
                    'karyawan_id' => $essKaryawan->id,
                    'periode'     => $lastPeriode,
                ],
                [
                    'tipe_payroll'       => 'Bulanan',
                    'tanggal_mulai'      => now()->subMonths(2)->day(26)->toDateString(),
                    'tanggal_selesai'    => now()->subMonth()->day(25)->toDateString(),
                    'tanggal_pembayaran' => now()->subMonth()->endOfMonth()->toDateString(),
                    'gaji_pokok'         => 4200000,
                    'tunjangan_makan'    => 450000,
                    'tunjangan_hadir'    => 300000,
                    'total_pendapatan'   => 4950000,
                    'potongan_bpjs'      => 150000,
                    'total_potongan'     => 150000,
                    'gaji_bersih'        => 4800000,
                    'status'             => 'Paid',
                ]
            );

            Cuti::firstOrCreate(
                [
                    'karyawan_id'   => $essKaryawan->id,
                    'tanggal_mulai' => now()->addDays(5)->toDateString(),
                ],
                [
                    'tanggal_selesai' => now()->addDays(6)->toDateString(),
                    'jumlah_hari'     => 2,
                    'jenis_cuti'      => 'Cuti Tahunan',
                    'keterangan'      => 'Acara keluarga (contoh pengajuan ESS untuk tes approval HRD)',
                    'status'          => 'Pending',
                ]
            );
        }
    }
}
