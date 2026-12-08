<?php

namespace Database\Seeders;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class KaryawanRoleAccountSeeder extends Seeder
{
    public const DEFAULT_PASSWORD = 'password123';

    /**
     * Memastikan setiap Karyawan aktif yang belum memiliki akun login otomatis dibuatkan
     * akun User + ditautkan (`karyawans.user_id`) + diberi base role `karyawan`
     * dan role divisi sesuai departemen/jabatannya secara idempotent.
     *
     * Aman dijalankan berulang kali: tidak menimpa password atau role custom user yang sudah ada.
     */
    public function run(): void
    {
        Role::firstOrCreate(['name' => 'karyawan', 'guard_name' => 'web']);

        $karyawans = Karyawan::with(['departemen', 'user'])
            ->where(function ($q) {
                $q->whereNull('status_pegawai')
                    ->orWhere('status_pegawai', 'Aktif');
            })
            ->orderBy('id')
            ->get();

        foreach ($karyawans as $karyawan) {
            $rolesToEnsure = $this->resolveRolesForKaryawan($karyawan);

            foreach ($rolesToEnsure as $roleName) {
                Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            }

            if ($karyawan->user) {
                // Jangan timpa password atau cabut role tambahan yang sudah di-set admin;
                // cukup pastikan minimal memiliki base role `karyawan`.
                if (! $karyawan->user->hasRole('karyawan')) {
                    $karyawan->user->assignRole('karyawan');
                }
                continue;
            }

            $slug = Str::slug($karyawan->nip ?: $karyawan->nama, '.');
            $baseLocal = $slug !== '' ? $slug : 'karyawan.' . $karyawan->id;
            $email = strtolower($baseLocal) . '@ttcgroup.io';

            // Hindari bentrok email jika sudah dipakai akun lain yang bukan milik karyawan ini
            $suffix = 1;
            while (User::where('email', $email)->whereHas('karyawan', fn ($q) => $q->where('id', '!=', $karyawan->id))->exists()) {
                $email = strtolower($baseLocal) . '.' . $suffix . '@ttcgroup.io';
                $suffix++;
            }

            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name'              => $karyawan->nama,
                    'password'          => Hash::make(self::DEFAULT_PASSWORD),
                    'email_verified_at' => now(),
                ]
            );

            foreach ($rolesToEnsure as $roleName) {
                if (! $user->hasRole($roleName)) {
                    $user->assignRole($roleName);
                }
            }

            $karyawan->update(['user_id' => $user->id]);
        }
    }

    /**
     * Petakan departemen & jabatan karyawan ke role ERP + base role `karyawan`.
     *
     * @return array<int, string>
     */
    protected function resolveRolesForKaryawan(Karyawan $karyawan): array
    {
        $roles = ['karyawan'];

        $deptCode = strtoupper(trim((string) ($karyawan->departemen?->kode ?? '')));
        $deptName = strtolower(trim((string) ($karyawan->departemen?->nama_departemen ?? '')));
        $jabatan = strtolower(trim((string) ($karyawan->jabatan ?? '')));

        // Helper / borongan non-admin cukup base role `karyawan` (ESS)
        if (str_contains($jabatan, 'helper') || str_contains($jabatan, 'borongan')) {
            return $roles;
        }

        $divisionRole = match (true) {
            in_array($deptCode, ['DEPT-MGT', 'MGT'], true) || str_contains($jabatan, 'direktur') => 'direktur',
            in_array($deptCode, ['DEPT-HRD', 'HRD'], true) || str_contains($deptName, 'hrd') || str_contains($jabatan, 'hr') => 'hrd',
            in_array($deptCode, ['DEPT-FIN', 'FIN', 'ACC'], true) || str_contains($deptName, 'finance') || str_contains($deptName, 'keuangan') => 'finance',
            in_array($deptCode, ['DEPT-MKT', 'MKT', 'SLS'], true) || str_contains($deptName, 'marketing') || str_contains($deptName, 'sales') => 'marketing',
            in_array($deptCode, ['DEPT-PRC', 'PRC', 'PRCHS'], true) || str_contains($deptName, 'purchasing') => 'purchasing',
            in_array($deptCode, ['DEPT-PPIC', 'PPIC'], true) || str_contains($deptName, 'ppic') => 'ppic',
            in_array($deptCode, ['DEPT-PRCT', 'PRCT'], true) || str_contains($deptName, 'pra cetak') || str_contains($deptName, 'pracetak') => 'pracetak',
            in_array($deptCode, ['PRT', 'PRNT'], true) || str_contains($deptName, 'printing') => 'printing',
            in_array($deptCode, ['DIEM'], true) || str_contains($deptName, 'die making') => 'die_making',
            in_array($deptCode, ['FNSH', 'FINSH'], true) || str_contains($deptName, 'finishing') => 'finishing',
            in_array($deptCode, ['DEPT-WH', 'WH', 'GDG'], true) || str_contains($deptName, 'warehouse') || str_contains($deptName, 'gudang') => 'warehouse',
            default => null,
        };

        if ($divisionRole !== null) {
            $roles[] = $divisionRole;
        }

        return array_values(array_unique($roles));
    }
}
