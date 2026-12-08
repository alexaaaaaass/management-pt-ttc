<?php

namespace App\Support\Filament;

use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;

class PeriodDatePicker
{
    /**
     * Normalisasi input tanggal atau periode ('YYYY-MM', 'YYYY-MM-DD', DateTimeInterface)
     * menjadi format periode standar 'YYYY-MM' untuk penyimpanan database dan kalkulasi HRD.
     */
    public static function toPeriod(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('Y-m');
        }

        $str = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{2})$/', $str, $m)) {
            return $m[1] . '-' . $m[2];
        }

        try {
            return Carbon::parse($str)->format('Y-m');
        } catch (\Throwable) {
            return $str;
        }
    }

    /**
     * Konversi nilai 'YYYY-MM' atau tanggal menjadi 'YYYY-MM-DD' untuk native HTML5 date picker.
     * Menghindari overflow tanggal 29/30/31 saat parse bulan pendek (mis. Februari).
     */
    public static function toDateString(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->toDateString();
        }

        $str = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{2})$/', $str, $m)) {
            return $m[1] . '-' . $m[2] . '-01';
        }

        try {
            return Carbon::parse($str)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Membuat Filament DatePicker untuk field periode yang tampil dengan pemilih kalender
     * standar namun tetap menyimpan nilai 'YYYY-MM' ke database.
     */
    public static function make(
        string $name = 'periode',
        string $label = 'Periode',
        bool $defaultToCurrentMonth = true
    ): DatePicker {
        $picker = DatePicker::make($name)
            ->label($label)
            ->format('Y-m')
            ->afterStateHydrated(static function (DatePicker $component, mixed $state): void {
                $component->state(self::toDateString($state));
            })
            ->dehydrateStateUsing(static fn (mixed $state): ?string => self::toPeriod($state));

        if ($defaultToCurrentMonth) {
            $picker->default(static fn (): string => now()->startOfMonth()->toDateString());
        }

        return $picker;
    }
}
