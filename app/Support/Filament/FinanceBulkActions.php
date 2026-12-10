<?php

namespace App\Support\Filament;

use Filament\Notifications\Notification;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared Filament table bulk actions for all Finance sub-menus.
 */
class FinanceBulkActions
{
    public static function formatRupiah(float $value): string
    {
        $abs = abs($value);
        $decimals = fmod(round($abs, 2), 1.0) !== 0.0 ? 2 : 0;

        return ($value < 0 ? '-Rp ' : 'Rp ') . number_format($abs, $decimals, ',', '.');
    }

    /**
     * Summarize a single monetary column across selected rows.
     */
    public static function amountSummary(
        string $column = 'nominal',
        string $label = 'Hitung Total Terpilih',
        string $metricLabel = 'Total Nominal',
    ): BulkAction {
        return BulkAction::make('summaryAmount_' . $column)
            ->label($label)
            ->icon('heroicon-o-calculator')
            ->color('info')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($column, $metricLabel): void {
                $total = (float) $records->sum(fn (Model $record) => (float) ($record->{$column} ?? 0));

                Notification::make()
                    ->title($records->count() . ' data dipilih')
                    ->body($metricLabel . ': ' . self::formatRupiah($total))
                    ->info()
                    ->send();
            });
    }

    /**
     * Summarize inflow vs outflow totals across selected rows (Kas / Bank).
     */
    public static function splitSummary(
        string $typeColumn,
        string $inValue,
        string $outValue,
        string $amountColumn = 'nominal',
        string $inLabel = 'Masuk',
        string $outLabel = 'Keluar',
    ): BulkAction {
        return BulkAction::make('summarySplit')
            ->label('Ringkas Nominal Terpilih')
            ->icon('heroicon-o-calculator')
            ->color('info')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($typeColumn, $inValue, $outValue, $amountColumn, $inLabel, $outLabel): void {
                $inSum = 0.0;
                $outSum = 0.0;

                foreach ($records as $record) {
                    $amount = (float) ($record->{$amountColumn} ?? 0);
                    if ($record->{$typeColumn} === $inValue) {
                        $inSum += $amount;
                    } elseif ($record->{$typeColumn} === $outValue) {
                        $outSum += $amount;
                    }
                }

                $net = $inSum - $outSum;

                Notification::make()
                    ->title($records->count() . ' transaksi dipilih')
                    ->body(
                        "{$inLabel}: " . self::formatRupiah($inSum)
                        . " · {$outLabel}: " . self::formatRupiah($outSum)
                        . ' · Selisih: ' . self::formatRupiah($net)
                    )
                    ->info()
                    ->send();
            });
    }

    /**
     * Summarize billed, paid, and remaining amounts across Invoices / PO Billings.
     */
    public static function receivablePayableSummary(
        string $totalColumn = 'grand_total',
        string $paidColumn = 'total_payment',
        string $remainColumn = 'sisa_tagihan',
        string $label = 'Ringkas Tagihan Terpilih',
    ): BulkAction {
        return BulkAction::make('summaryBilling')
            ->label($label)
            ->icon('heroicon-o-calculator')
            ->color('info')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($totalColumn, $paidColumn, $remainColumn): void {
                $total = 0.0;
                $paid = 0.0;
                $remain = 0.0;

                foreach ($records as $record) {
                    $total += (float) ($record->{$totalColumn} ?? 0);
                    $paid += (float) ($record->{$paidColumn} ?? 0);
                    $remain += (float) ($record->{$remainColumn} ?? 0);
                }

                Notification::make()
                    ->title($records->count() . ' tagihan dipilih')
                    ->body(
                        'Total: ' . self::formatRupiah($total)
                        . ' · Terbayar: ' . self::formatRupiah($paid)
                        . ' · Sisa: ' . self::formatRupiah($remain)
                    )
                    ->info()
                    ->send();
            });
    }

    /**
     * Safe bulk delete invoking accounting/service cleanup and skipping protected rows.
     */
    public static function safeDelete(
        callable $deleter,
        ?callable $canDelete = null,
        string $label = 'Hapus Data Terpilih',
        ?string $modalDescription = null,
    ): DeleteBulkAction {
        $action = DeleteBulkAction::make()
            ->label($label);

        if ($modalDescription !== null) {
            $action->modalDescription($modalDescription);
        }

        return $action->action(function (Collection $records) use ($deleter, $canDelete): void {
            $deleted = 0;
            $skipped = 0;

            foreach ($records as $record) {
                if ($canDelete !== null && ! $canDelete($record)) {
                    $skipped++;
                    continue;
                }

                try {
                    $result = $deleter($record);
                    if ($result === false) {
                        $skipped++;
                    } else {
                        $deleted++;
                    }
                } catch (\Throwable) {
                    $skipped++;
                }
            }

            if ($deleted > 0 && $skipped === 0) {
                Notification::make()
                    ->title("Berhasil menghapus {$deleted} data")
                    ->success()
                    ->send();
            } elseif ($deleted > 0) {
                Notification::make()
                    ->title('Penghapusan massal selesai sebagian')
                    ->body("Berhasil dihapus: {$deleted}. Dilewati: {$skipped} (terkait transaksi/aturan).")
                    ->warning()
                    ->send();
            } else {
                Notification::make()
                    ->title('Tidak ada data yang dihapus')
                    ->body("{$skipped} data dilewati karena masih terhubung ke transaksi atau dilindungi aturan akuntansi.")
                    ->warning()
                    ->send();
            }
        });
    }

    /**
     * Stream selected table rows as a UTF-8 BOM CSV file.
     *
     * @param  array<int, string>  $headers
     */
    public static function csvExport(
        string $filenamePrefix,
        array $headers,
        callable $rowMapper,
        string $label = 'Export CSV Terpilih',
    ): BulkAction {
        return BulkAction::make('exportCsv_' . $filenamePrefix)
            ->label($label)
            ->icon('heroicon-o-arrow-down-tray')
            ->color('success')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($filenamePrefix, $headers, $rowMapper) {
                $filename = $filenamePrefix . '-' . now('Asia/Jakarta')->format('Ymd-His') . '.csv';

                return response()->streamDownload(function () use ($records, $headers, $rowMapper): void {
                    $out = fopen('php://output', 'w');
                    fwrite($out, "\xEF\xBB\xBF");
                    fputcsv($out, $headers);
                    foreach ($records as $record) {
                        fputcsv($out, $rowMapper($record));
                    }
                    fclose($out);
                }, $filename, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                ]);
            });
    }
}
