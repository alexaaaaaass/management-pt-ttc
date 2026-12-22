<?php

namespace App\Support\Filament;

use App\Models\MasterDepartemen;
use App\Services\HR\HrRecapService;
use Filament\Actions\Action;
use Filament\Forms;

class HrPdfActions
{
    public static function periodRecapAction(
        string $name,
        string $label,
        string $routeName,
        array $routeFixedParams = [],
        string $defaultMode = 'bulan',
        array $modeOptions = [
            'bulan'   => 'Per Bulan (Kalender)',
            'cutoff'  => 'Per Bulan (Cut-off HRD 26–25)',
            'tanggal' => 'Rentang Tanggal Kustom',
            'tahunan' => 'Setahun Penuh',
            'semua'   => 'Semua Periode',
        ],
        ?array $statusOptions = [
            ''         => 'Semua Status',
            'Pending'  => 'Pending',
            'Approved' => 'Approved',
            'Rejected' => 'Rejected',
        ],
        bool $includeDepartemen = true,
        string $color = 'info',
        bool $outlined = true,
        array $extraFields = [],
        array $extraParamKeys = []
    ): Action {
        $currentYear = now()->year;
        $years = array_combine(
            range($currentYear - 4, $currentYear + 1),
            range($currentYear - 4, $currentYear + 1)
        );

        $schema = [
            Forms\Components\Select::make('mode_periode')
                ->label('Mode Periode')
                ->options($modeOptions)
                ->default($defaultMode)
                ->live()
                ->required(),

            Forms\Components\Grid::make(2)
                ->schema([
                    Forms\Components\Select::make('bulan')
                        ->label('Bulan')
                        ->options(HrRecapService::BULAN_OPTIONS)
                        ->default(now()->month)
                        ->visible(fn (Forms\Get $get) => in_array($get('mode_periode'), ['bulan', 'cutoff'], true)),

                    Forms\Components\Select::make('tahun')
                        ->label('Tahun')
                        ->options($years)
                        ->default($currentYear)
                        ->visible(fn (Forms\Get $get) => in_array($get('mode_periode'), ['bulan', 'cutoff', 'tahunan'], true)),
                ]),

            Forms\Components\Grid::make(2)
                ->schema([
                    Forms\Components\DatePicker::make('tanggal_dari')
                        ->label('Dari Tanggal')
                        ->default(now()->startOfMonth()->toDateString())
                        ->visible(fn (Forms\Get $get) => $get('mode_periode') === 'tanggal')
                        ->required(fn (Forms\Get $get) => $get('mode_periode') === 'tanggal'),

                    Forms\Components\DatePicker::make('tanggal_sampai')
                        ->label('Sampai Tanggal')
                        ->default(now()->endOfMonth()->toDateString())
                        ->visible(fn (Forms\Get $get) => $get('mode_periode') === 'tanggal')
                        ->required(fn (Forms\Get $get) => $get('mode_periode') === 'tanggal'),
                ]),
        ];

        $groupFields = array_values(array_filter([
            $includeDepartemen
                ? Forms\Components\Select::make('departemen_id')
                    ->label('Departemen')
                    ->options(fn () => ['' => 'Semua Departemen'] + MasterDepartemen::orderBy('nama_departemen')->pluck('nama_departemen', 'id')->toArray())
                    ->searchable()
                    ->default('')
                : null,

            $statusOptions !== null
                ? Forms\Components\Select::make('status')
                    ->label('Status')
                    ->options($statusOptions)
                    ->default('')
                : null,
        ]));

        if (! empty($groupFields)) {
            $schema[] = Forms\Components\Grid::make(count($groupFields))->schema($groupFields);
        }

        foreach ($extraFields as $field) {
            $schema[] = $field;
        }

        $action = Action::make($name)
            ->label($label)
            ->icon('heroicon-o-printer')
            ->color($color)
            ->modalHeading($label)
            ->modalDescription('Pilih periode data yang ingin dilihat / diunduh melalui preview PDF.')
            ->modalSubmitActionLabel('Buka Preview PDF')
            ->form($schema)
            ->action(function (array $data, $livewire) use ($routeName, $routeFixedParams, $extraParamKeys) {
                $params = array_merge($routeFixedParams, [
                    'mode_periode'   => $data['mode_periode'] ?? 'bulan',
                    'bulan'          => $data['bulan'] ?? now()->month,
                    'tahun'          => $data['tahun'] ?? now()->year,
                    'tanggal_dari'   => $data['tanggal_dari'] ?? null,
                    'tanggal_sampai' => $data['tanggal_sampai'] ?? null,
                    'departemen_id'  => $data['departemen_id'] ?? null,
                    'status'         => $data['status'] ?? null,
                ]);

                foreach ($extraParamKeys as $key) {
                    if (array_key_exists($key, $data)) {
                        $params[$key] = $data[$key];
                    }
                }

                $filtered = array_filter($params, fn ($v) => $v !== null && $v !== '');
                $url = route($routeName, $filtered);
                $livewire->js('window.open(' . json_encode($url) . ", '_blank')");
            });

        if ($outlined) {
            $action->outlined();
        }

        return $action;
    }
}
