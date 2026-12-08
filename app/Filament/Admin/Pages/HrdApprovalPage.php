<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Resources\CutiResource;
use App\Filament\Admin\Resources\IzinResource;
use App\Filament\Admin\Resources\LemburResource;
use App\Models\Cuti;
use App\Models\Izin;
use App\Models\Lembur;
use App\Models\PengPinjaman;
use App\Support\Filament\ShieldProtectedPage;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class HrdApprovalPage extends Page
{
    use ShieldProtectedPage;
    protected static ?string $navigationIcon = 'heroicon-o-check-badge';
    protected static string $view = 'filament.admin.pages.hrd-approval-page';
    protected static ?string $navigationLabel = 'Izin, Cuti & Lembur';
    protected static ?string $title = 'Izin, Cuti & Lembur';
    protected static ?string $navigationGroup = 'HRD';
    protected static ?int $navigationSort = 4;

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Pusat persetujuan pengajuan cuti, izin/scorsing, lembur, dan pinjaman karyawan';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('kelolaIzin')
                ->label('Izin & Scorsing')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->outlined()
                ->url(fn () => IzinResource::getUrl('index')),

            Actions\Action::make('kelolaCuti')
                ->label('Cuti')
                ->icon('heroicon-o-calendar')
                ->color('gray')
                ->outlined()
                ->url(fn () => CutiResource::getUrl('index')),

            Actions\Action::make('kelolaLembur')
                ->label('Lembur')
                ->icon('heroicon-o-clock')
                ->color('gray')
                ->outlined()
                ->url(fn () => LemburResource::getUrl('index')),

            Actions\Action::make('rekapCuti')
                ->label('Rekap Cuti')
                ->icon('heroicon-o-calendar-days')
                ->color('gray')
                ->outlined()
                ->url(fn () => RekapCutiTahunan::getUrl()),
        ];
    }

    public string $activeTab = 'cuti';
    public bool $onlyPending = false;

    public static function getNavigationBadge(): ?string
    {
        $cnt = \App\Support\AppCache::badgeHrdApprovalPending();

        return $cnt > 0 ? (string) $cnt : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
    }

    public function approveItem(string $type, int $id): void
    {
        abort_unless(static::canAccess(), 403);

        $model = $this->resolveModel($type, $id);
        if (! $model) {
            return;
        }

        $model->update([
            'status'      => 'Approved',
            'approved_by' => auth()->user()?->name ?? 'Admin HRD',
            'approved_at' => now(),
        ]);

        $this->notifyEmployeeDecision($model, $type, 'Approved');

        Notification::make()->title('Pengajuan disetujui (Approved)')->success()->send();
    }

    public function rejectItem(string $type, int $id): void
    {
        abort_unless(static::canAccess(), 403);

        $model = $this->resolveModel($type, $id);
        if (! $model) {
            return;
        }

        $model->update([
            'status'      => 'Rejected',
            'approved_by' => auth()->user()?->name ?? 'Admin HRD',
            'approved_at' => now(),
        ]);

        $this->notifyEmployeeDecision($model, $type, 'Rejected');

        Notification::make()->title('Pengajuan ditolak (Rejected)')->danger()->send();
    }

    protected function notifyEmployeeDecision($model, string $type, string $status): void
    {
        try {
            $employeeUser = $model->karyawan?->user;
            if (! $employeeUser) {
                return;
            }

            $typeLabel = match ($type) {
                'cuti'     => 'Pengajuan Cuti',
                'izin'     => 'Pengajuan Izin / Sakit',
                'lembur'   => 'Pengajuan Lembur',
                'pinjaman' => 'Pengajuan Kasbon / Pinjaman',
                default    => 'Pengajuan HRD',
            };

            $isApproved = $status === 'Approved';
            $notif = Notification::make()
                ->title("{$typeLabel} " . ($isApproved ? 'Disetujui' : 'Ditolak'))
                ->body(
                    ($isApproved
                        ? "{$typeLabel} Anda telah disetujui oleh "
                        : "{$typeLabel} Anda ditolak oleh ")
                    . (auth()->user()?->name ?? 'HRD') . '.'
                );

            if ($isApproved) {
                $notif->success();
            } else {
                $notif->danger();
            }

            $notif->sendToDatabase($employeeUser);
        } catch (\Throwable) {
            // Jangan gagalkan approval jika notifikasi database bermasalah
        }
    }

    protected function resolveModel(string $type, int $id)
    {
        return match ($type) {
            'cuti'     => Cuti::find($id),
            'izin'     => Izin::find($id),
            'lembur'   => Lembur::find($id),
            'pinjaman' => PengPinjaman::find($id),
            default    => null,
        };
    }

    public function getCounts(): array
    {
        return [
            'cuti'     => Cuti::where('status', 'Pending')->count(),
            'izin'     => Izin::where('status', 'Pending')->count(),
            'lembur'   => Lembur::where('status', 'Pending')->count(),
            'pinjaman' => PengPinjaman::where('status', 'Pending')->count(),
        ];
    }

    public function getItems()
    {
        $q = match ($this->activeTab) {
            'izin'     => Izin::with('karyawan'),
            'lembur'   => Lembur::with('karyawan'),
            'pinjaman' => PengPinjaman::with('karyawan'),
            default    => Cuti::with('karyawan'),
        };

        if ($this->onlyPending) {
            $q->where('status', 'Pending');
        }

        return $q->orderByDesc('id')->limit(100)->get();
    }
}
