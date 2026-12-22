<?php

namespace App\Support\Filament;

use App\Models\Karyawan;
use App\Models\MasterDepartemen;
use App\Services\HR\HrRecapService;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

class HrTableFilters
{
    public static function yearOptions(): array
    {
        $cur = now()->year;
        $years = range($cur - 4, $cur + 1);

        return array_combine($years, $years);
    }

    /**
     * Resolusi pasangan ['dari' => Y-m-d|null, 'sampai' => Y-m-d|null] dari filter Tahun, Bulan, Dari, Sampai.
     */
    protected static function resolveRangeFromFilterData(array $data): array
    {
        $dari = $data['dari'] ?? null;
        $sampai = $data['sampai'] ?? null;
        $tahun = ! empty($data['tahun']) ? (int) $data['tahun'] : null;
        $bulan = ! empty($data['bulan']) ? (int) $data['bulan'] : null;

        if ($dari || $sampai) {
            return [$dari ?: null, $sampai ?: null, $tahun, $bulan];
        }

        if ($tahun && $bulan) {
            $anchor = Carbon::create($tahun, $bulan, 1);

            return [$anchor->copy()->startOfMonth()->toDateString(), $anchor->copy()->endOfMonth()->toDateString(), null, null];
        }

        return [null, null, $tahun, $bulan];
    }

    protected static function periodIndicators(array $data, string $label): array
    {
        $indicators = [];
        if (! empty($data['tahun'])) {
            $indicators['tahun'] = "{$label}: Tahun {$data['tahun']}";
        }
        if (! empty($data['bulan'])) {
            $nm = HrRecapService::BULAN_OPTIONS[(int) $data['bulan']] ?? $data['bulan'];
            $indicators['bulan'] = "{$label}: Bulan {$nm}";
        }
        if (! empty($data['dari'])) {
            $indicators['dari'] = "{$label} dari {$data['dari']}";
        }
        if (! empty($data['sampai'])) {
            $indicators['sampai'] = "{$label} s/d {$data['sampai']}";
        }

        return $indicators;
    }

    protected static function periodFormSchema(): array
    {
        return [
            Select::make('tahun')
                ->label('Per Tahun')
                ->options(self::yearOptions())
                ->placeholder('Semua Tahun'),
            Select::make('bulan')
                ->label('Per Bulan')
                ->options(HrRecapService::BULAN_OPTIONS)
                ->placeholder('Semua Bulan'),
            DatePicker::make('dari')->label('Dari Tanggal'),
            DatePicker::make('sampai')->label('Sampai Tanggal'),
        ];
    }

    /**
     * Filter lengkap (Tahun, Bulan, dan Rentang Tanggal Dari-Sampai) untuk kolom tanggal tunggal.
     */
    public static function periodFilter(
        string $column,
        string $name = 'periode_tanggal',
        string $label = 'Periode'
    ): Filter {
        return Filter::make($name)
            ->label($label)
            ->form(self::periodFormSchema())
            ->columns(2)
            ->indicateUsing(fn (array $data): array => self::periodIndicators($data, $label))
            ->query(function (Builder $query, array $data) use ($column): Builder {
                [$dari, $sampai, $tahun, $bulan] = self::resolveRangeFromFilterData($data);

                return $query
                    ->when($tahun, fn (Builder $q) => $q->whereYear($column, $tahun))
                    ->when($bulan, fn (Builder $q) => $q->whereMonth($column, $bulan))
                    ->when($dari, fn (Builder $q) => $q->whereDate($column, '>=', $dari))
                    ->when($sampai, fn (Builder $q) => $q->whereDate($column, '<=', $sampai));
            });
    }

    /**
     * Filter lengkap (Tahun, Bulan, Dari-Sampai) untuk rentang tanggal overlap (mis. Cuti, Borongan).
     */
    public static function overlapPeriodFilter(
        string $startColumn = 'tanggal_mulai',
        string $endColumn = 'tanggal_selesai',
        string $name = 'periode_tanggal',
        string $label = 'Periode'
    ): Filter {
        return Filter::make($name)
            ->label($label)
            ->form(self::periodFormSchema())
            ->columns(2)
            ->indicateUsing(fn (array $data): array => self::periodIndicators($data, $label))
            ->query(function (Builder $query, array $data) use ($startColumn, $endColumn): Builder {
                [$dari, $sampai, $tahun, $bulan] = self::resolveRangeFromFilterData($data);

                if ($dari || $sampai) {
                    return $query->where(function (Builder $q) use ($startColumn, $endColumn, $dari, $sampai) {
                        if ($dari && $sampai) {
                            $q->whereBetween($startColumn, [$dari, $sampai])
                                ->orWhereBetween($endColumn, [$dari, $sampai])
                                ->orWhere(function (Builder $sub) use ($startColumn, $endColumn, $dari, $sampai) {
                                    $sub->whereDate($startColumn, '<=', $dari)->whereDate($endColumn, '>=', $sampai);
                                });
                        } elseif ($dari) {
                            $q->whereDate($endColumn, '>=', $dari);
                        } else {
                            $q->whereDate($startColumn, '<=', $sampai);
                        }
                    });
                }

                return $query
                    ->when($tahun, fn (Builder $q) => $q->where(function (Builder $sub) use ($startColumn, $endColumn, $tahun) {
                        $sub->whereYear($startColumn, $tahun)->orWhereYear($endColumn, $tahun);
                    }))
                    ->when($bulan, fn (Builder $q) => $q->where(function (Builder $sub) use ($startColumn, $endColumn, $bulan) {
                        $sub->whereMonth($startColumn, $bulan)->orWhereMonth($endColumn, $bulan);
                    }));
            });
    }

    /**
     * Filter Periode untuk kolom string 'YYYY-MM' (Gaji, Potongan Tunjangan, Bonus).
     */
    public static function stringPeriodFilter(
        string $column = 'periode',
        string $name = 'rentang_periode',
        string $label = 'Periode (Tahun/Bulan/Rentang)'
    ): Filter {
        return Filter::make($name)
            ->label($label)
            ->form([
                Select::make('tahun')
                    ->label('Per Tahun')
                    ->options(self::yearOptions())
                    ->placeholder('Semua Tahun'),
                Select::make('bulan')
                    ->label('Per Bulan')
                    ->options(HrRecapService::BULAN_OPTIONS)
                    ->placeholder('Semua Bulan'),
                PeriodDatePicker::make('dari', 'Dari Periode', defaultToCurrentMonth: false),
                PeriodDatePicker::make('sampai', 'Sampai Periode', defaultToCurrentMonth: false),
            ])
            ->columns(2)
            ->indicateUsing(function (array $data) use ($label): array {
                $indicators = [];
                if (! empty($data['tahun'])) {
                    $indicators['tahun'] = "{$label}: Tahun {$data['tahun']}";
                }
                if (! empty($data['bulan'])) {
                    $nm = HrRecapService::BULAN_OPTIONS[(int) $data['bulan']] ?? $data['bulan'];
                    $indicators['bulan'] = "{$label}: Bulan {$nm}";
                }
                if (! empty($data['dari'])) {
                    $indicators['dari'] = "{$label} >= " . PeriodDatePicker::toPeriod($data['dari']);
                }
                if (! empty($data['sampai'])) {
                    $indicators['sampai'] = "{$label} <= " . PeriodDatePicker::toPeriod($data['sampai']);
                }

                return $indicators;
            })
            ->query(function (Builder $query, array $data) use ($column): Builder {
                $dari = PeriodDatePicker::toPeriod($data['dari'] ?? null);
                $sampai = PeriodDatePicker::toPeriod($data['sampai'] ?? null);
                $tahun = ! empty($data['tahun']) ? (int) $data['tahun'] : null;
                $bulan = ! empty($data['bulan']) ? str_pad((string) ((int) $data['bulan']), 2, '0', STR_PAD_LEFT) : null;

                if ($dari || $sampai) {
                    return $query
                        ->when($dari, fn (Builder $q) => $q->where($column, '>=', $dari))
                        ->when($sampai, fn (Builder $q) => $q->where($column, '<=', $sampai));
                }

                if ($tahun && $bulan) {
                    return $query->where($column, 'like', "{$tahun}-{$bulan}%");
                }

                return $query
                    ->when($tahun, fn (Builder $q) => $q->where($column, 'like', "{$tahun}-%"))
                    ->when($bulan, fn (Builder $q) => $q->where($column, 'like', "%-{$bulan}%"));
            });
    }

    public static function departemen(string $name = 'departemen_id'): SelectFilter
    {
        return SelectFilter::make($name)
            ->label('Departemen')
            ->options(fn () => MasterDepartemen::orderBy('nama_departemen')->pluck('nama_departemen', 'id')->toArray())
            ->searchable()
            ->query(function (Builder $query, array $data): Builder {
                $deptId = $data['value'] ?? null;
                if (blank($deptId)) {
                    return $query;
                }

                return $query->whereHas('karyawan', fn (Builder $q) => $q->where('departemen_id', (int) $deptId));
            });
    }

    public static function departemenColumn(): TextColumn
    {
        return TextColumn::make('karyawan.departemen.nama_departemen')
            ->label('Departemen')
            ->placeholder('-')
            ->badge()
            ->color('gray')
            ->searchable()
            ->sortable()
            ->description(fn ($record): ?string => $record->karyawan?->jabatan ?: null);
    }

    public static function karyawanDeptHelper(mixed $karyawanId): ?string
    {
        if (blank($karyawanId)) {
            return null;
        }

        $k = Karyawan::with('departemen')->find((int) $karyawanId);
        if (! $k) {
            return null;
        }

        $dept = $k->departemen?->nama_departemen ?: 'Belum diatur';
        $jab = $k->jabatan ?: '-';
        $nip = $k->nip ?: '-';

        return "Departemen: {$dept} · Jabatan: {$jab} · NIP: {$nip}";
    }
}
