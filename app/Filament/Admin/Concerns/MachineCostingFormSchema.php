<?php

namespace App\Filament\Admin\Concerns;

use App\Models\Concerns\HasMachineCosting;
use App\Support\MoneyHelper;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\HtmlString;

class MachineCostingFormSchema
{
    /**
     * @return array<int, Section>
     */
    public static function formSections(string $speedUnitLabel = 'pcs/jam', string $speedPlaceholder = 'Contoh: 5000'): array
    {
        return [
            Section::make('Parameter Kecepatan & Setup Standar')
                ->description('Digunakan otomatis saat memilih mesin pada Kalkulator HPP Order Confirmation.')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('kecepatan_standar')
                            ->label("Kecepatan Standar ({$speedUnitLabel})")
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->placeholder($speedPlaceholder),

                        TextInput::make('waktu_setup_default')
                            ->label('Waktu Setup / Makeready Standar (menit)')
                            ->numeric()
                            ->minValue(0)
                            ->default(60)
                            ->suffix('menit'),
                    ]),
                ]),

            Section::make('Aset & Penyusutan Mesin (Metode Garis Lurus)')
                ->description('Penyusutan per jam otomatis dihitung dari (Nilai Perolehan - Nilai Residu) / Umur Ekonomis / Jam Kerja per Bulan.')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('nilai_perolehan')
                            ->label('Nilai Perolehan / Harga Aset Mesin (Rp)')
                            ->prefix('Rp')
                            ->currencyMask(2)
                            ->default(0)
                            ->live(onBlur: true),

                        TextInput::make('nilai_residu')
                            ->label('Nilai Residu / Nilai Sisa (Rp)')
                            ->prefix('Rp')
                            ->currencyMask(2)
                            ->default(0)
                            ->live(onBlur: true),
                    ]),

                    Grid::make(3)->schema([
                        TextInput::make('umur_ekonomis_bulan')
                            ->label('Umur Ekonomis (Bulan)')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->default(60)
                            ->suffix('bulan')
                            ->helperText('Contoh: 60 bulan (5 th) atau 120 bulan (10 th)')
                            ->live(onBlur: true),

                        TextInput::make('jam_kerja_per_bulan')
                            ->label('Jam Kerja Efektif / Bulan')
                            ->numeric()
                            ->minValue(1)
                            ->default(176)
                            ->suffix('jam')
                            ->helperText('Standar 1 shift: 22 hari x 8 jam = 176 jam')
                            ->live(onBlur: true),

                        TextInput::make('tarif_penyusutan_per_jam_override')
                            ->label('Override Penyusutan / Jam (Opsional)')
                            ->prefix('Rp')
                            ->currencyMask(2)
                            ->nullable()
                            ->dehydrateStateUsing(fn ($state) => filled($state) && (float) (MoneyHelper::clean($state) ?? 0) > 0
                                ? (float) MoneyHelper::clean($state)
                                : null)
                            ->helperText('Kosongkan agar dihitung otomatis dari nilai aset.')
                            ->live(onBlur: true),
                    ]),
                ]),

            Section::make('Biaya Operasional Mesin per Jam')
                ->description('Beban utilitas, perawatan, dan operator mesin yang masuk ke HPP per jam jalan mesin.')
                ->schema([
                    Grid::make(3)->schema([
                        TextInput::make('biaya_listrik_per_jam')
                            ->label('Biaya Listrik & Utilitas / Jam (Rp)')
                            ->prefix('Rp')
                            ->currencyMask(2)
                            ->default(0)
                            ->live(onBlur: true),

                        TextInput::make('biaya_maintenance_per_jam')
                            ->label('Biaya Maintenance & Sparepart / Jam (Rp)')
                            ->prefix('Rp')
                            ->currencyMask(2)
                            ->default(0)
                            ->live(onBlur: true),

                        TextInput::make('biaya_operator_per_jam')
                            ->label('Biaya Operator Mesin / Jam (Rp)')
                            ->prefix('Rp')
                            ->currencyMask(2)
                            ->default(0)
                            ->live(onBlur: true),
                    ]),

                    Placeholder::make('machine_costing_summary')
                        ->hiddenLabel()
                        ->columnSpanFull()
                        ->content(function (Get $get): HtmlString {
                            $calc = HasMachineCosting::calculateCostingSummary([
                                'nilai_perolehan' => $get('nilai_perolehan'),
                                'nilai_residu' => $get('nilai_residu'),
                                'umur_ekonomis_bulan' => $get('umur_ekonomis_bulan'),
                                'jam_kerja_per_bulan' => $get('jam_kerja_per_bulan'),
                                'tarif_penyusutan_per_jam_override' => $get('tarif_penyusutan_per_jam_override'),
                                'biaya_listrik_per_jam' => $get('biaya_listrik_per_jam'),
                                'biaya_maintenance_per_jam' => $get('biaya_maintenance_per_jam'),
                                'biaya_operator_per_jam' => $get('biaya_operator_per_jam'),
                            ]);

                            $depTag = $calc['is_override_penyusutan'] ? 'Override Manual' : 'Garis Lurus Otomatis';

                            return new HtmlString(
                                '<div style="border: 1px solid rgba(148,163,184,0.25); border-radius: 10px; padding: 14px 16px; font-variant-numeric: tabular-nums;">'
                                . '<div style="font-size: 12px; font-weight: 600; margin-bottom: 10px;">Ringkasan Tarif Mesin untuk HPP</div>'
                                . '<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; font-size: 12px;">'
                                . '<div><div style="opacity: 0.7;">Penyusutan / Bulan</div><div style="font-size: 14px; font-weight: 600; margin-top: 2px;">Rp ' . (MoneyHelper::format($calc['penyusutan_per_bulan'], 0) ?? '0') . '</div></div>'
                                . '<div><div style="opacity: 0.7;">Penyusutan / Jam</div><div style="font-size: 14px; font-weight: 600; color: #d97706; margin-top: 2px;">Rp ' . (MoneyHelper::format($calc['penyusutan_per_jam'], 2) ?? '0') . '</div><div style="font-size: 11px; opacity: 0.68;">' . $depTag . '</div></div>'
                                . '<div><div style="opacity: 0.7;">Operasional / Jam</div><div style="font-size: 14px; font-weight: 600; margin-top: 2px;">Rp ' . (MoneyHelper::format($calc['tarif_operasional_per_jam'], 2) ?? '0') . '</div><div style="font-size: 11px; opacity: 0.68;">Listrik + Maint. + Operator</div></div>'
                                . '<div><div style="opacity: 0.7;">Total Tarif Mesin / Jam</div><div style="font-size: 14px; font-weight: 600; color: #3b82f6; margin-top: 2px;">Rp ' . (MoneyHelper::format($calc['total_tarif_per_jam'], 2) ?? '0') . '</div><div style="font-size: 11px; opacity: 0.68;">Operasional + Penyusutan</div></div>'
                                . '</div>'
                                . '</div>'
                            );
                        }),
                ]),
        ];
    }

    /**
     * @return array<int, TextColumn>
     */
    public static function tableColumns(): array
    {
        return [
            TextColumn::make('tarif_operasional_per_jam')
                ->label('Ops / Jam')
                ->formatStateUsing(fn ($state) => 'Rp ' . (MoneyHelper::format($state, 0) ?? '0'))
                ->alignEnd(),

            TextColumn::make('penyusutan_per_jam')
                ->label('Penyusutan / Jam')
                ->formatStateUsing(fn ($state) => 'Rp ' . (MoneyHelper::format($state, 0) ?? '0'))
                ->alignEnd(),

            TextColumn::make('total_tarif_per_jam')
                ->label('Total / Jam')
                ->formatStateUsing(fn ($state) => 'Rp ' . (MoneyHelper::format($state, 0) ?? '0'))
                ->weight('medium')
                ->alignEnd(),
        ];
    }
}
