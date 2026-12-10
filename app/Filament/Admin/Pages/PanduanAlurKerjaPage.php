<?php

namespace App\Filament\Admin\Pages;

use App\Services\Guide\DivisionWorkflowService;
use Filament\Pages\Page;

class PanduanAlurKerjaPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationGroup = 'Portal Karyawan';

    protected static ?string $navigationLabel = 'Alur Kerja Per Divisi';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Alur Kerja & SOP Per Divisi';

    protected static ?string $slug = 'alur-kerja-per-divisi';

    protected static string $view = 'filament.admin.pages.panduan-alur-kerja';

    public string $activeDivision = 'karyawan';

    /**
     * Halaman panduan kerja terbuka untuk seluruh user yang login di setiap divisi.
     */
    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function mount(): void
    {
        $service = app(DivisionWorkflowService::class);
        $divisions = $service->getDivisions();

        $requested = request()->query('divisi');
        if (is_string($requested) && isset($divisions[$requested])) {
            $this->activeDivision = $requested;
            return;
        }

        $primaryRole = auth()->user()?->getPrimaryDashboardRole();
        $this->activeDivision = $service->resolveDivisionKey($primaryRole);
    }

    public function selectDivision(string $divisionKey): void
    {
        $divisions = app(DivisionWorkflowService::class)->getDivisions();
        if (isset($divisions[$divisionKey])) {
            $this->activeDivision = $divisionKey;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getGuideDataProperty(): array
    {
        $service = app(DivisionWorkflowService::class);
        $divisions = $service->getDivisions();
        $userRoleKey = $service->resolveDivisionKey(auth()->user()?->getPrimaryDashboardRole());
        $current = $divisions[$this->activeDivision] ?? reset($divisions);

        return [
            'chain'            => $service->getEndToEndChain(),
            'divisions'        => $divisions,
            'current'          => $current,
            'userDivisionKey'  => $userRoleKey,
            'userDivisionName' => $divisions[$userRoleKey]['name'] ?? 'Portal Karyawan',
        ];
    }
}
