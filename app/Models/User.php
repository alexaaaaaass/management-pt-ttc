<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    public const DIVISION_ROLES = [
        'super_admin',
        'direktur',
        'hrd',
        'finance',
        'marketing',
        'purchasing',
        'ppic',
        'pracetak',
        'printing',
        'die_making',
        'finishing',
        'warehouse',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    public function canAccessErp(): bool
    {
        if ($this->hasRole('super_admin')) {
            return true;
        }

        // Blokir akses sistem jika akun terhubung ke karyawan yang sudah Nonaktif / Resign / PHK
        $statusPegawai = $this->karyawan()->value('status_pegawai');
        if ($statusPegawai && in_array($statusPegawai, ['Nonaktif', 'Resign', 'PHK'], true)) {
            return false;
        }

        return true;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->canAccessErp();
    }

    public function karyawan(): HasOne
    {
        return $this->hasOne(Karyawan::class, 'user_id');
    }

    public function getKaryawanId(): ?int
    {
        return $this->karyawan?->id;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    public function isHrdOrAdmin(): bool
    {
        return $this->hasAnyRole(['super_admin', 'hrd']);
    }

    public function isFinanceOrAdmin(): bool
    {
        return $this->hasAnyRole(['super_admin', 'finance', 'direktur']);
    }

    public function isEmployeeOnly(): bool
    {
        return $this->hasRole('karyawan') && ! $this->hasAnyRole(self::DIVISION_ROLES);
    }

    /**
     * Menentukan peran dashboard utama (prioritas dari level tertinggi ke spesifik divisi hingga ESS karyawan).
     */
    public function getPrimaryDashboardRole(): string
    {
        foreach (self::DIVISION_ROLES as $role) {
            if ($this->hasRole($role)) {
                return $role;
            }
        }

        return 'karyawan';
    }

    public function materialMovements()
    {
        return $this->hasMany(
            MaterialMovement::class,
            'created_by'
        );
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];
}