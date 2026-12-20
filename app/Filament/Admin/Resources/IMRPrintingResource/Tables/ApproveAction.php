<?php

namespace App\Filament\Admin\Resources\IMRPrintingResource\Tables;

use App\Models\ImrPrinting;
use App\Models\MaterialStock;
use App\Services\IMR\IMRPrintingService;
use App\Support\TaxType;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Tables;

class ApproveAction
{
    public static function make(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('approve')

            ->label('Approve')

            ->icon('heroicon-o-check')

            ->color('success')

            ->visible(
                fn (ImrPrinting $record)
                    => $record->status === 'Pending'
            )

            ->requiresConfirmation()

            ->modalWidth('6xl')

            ->modalHeading(fn (ImrPrinting $record) => 'Approve IMR · Stok ' . TaxType::label($record->resolved_tax_type))

            ->modalDescription(
                fn (ImrPrinting $record) => 'Masukkan jumlah material yang disetujui. Alokasi hanya mengambil dari keranjang stok ' . TaxType::label($record->resolved_tax_type) . ' (hard-block aktif).'
            )

            ->modalSubmitActionLabel('Approve')

            ->form(

                fn (ImrPrinting $record)
                    => self::approvalForm($record)

            )

        ->action(function (ImrPrinting $record, array $data) {

    self::approve($record, $data);

});
    }

    /*
    |--------------------------------------------------------------------------
    | Modal Form
    |--------------------------------------------------------------------------
    */

    protected static function approvalForm(
        ImrPrinting $record
    ): array
    {
        $schema = [];

        $record->loadMissing([
            'spk.salesOrder',
            'items.item.satuan',
            'pracetakProcess',
            'plateArchive',
        ]);

        $taxType = $record->resolved_tax_type;
        $taxLabel = TaxType::label($taxType);
        $itemIds = $record->items->pluck('item_id')->filter()->unique()->values()->all();
        $stocksByItem = MaterialStock::whereIn('item_id', $itemIds)
            ->where('tax_type', $taxType)
            ->get()
            ->keyBy('item_id');

        if ($record->request_plate) {
            $proc = $record->pracetakProcess;
            $arch = $record->plateArchive;
            $namaPlat = $proc?->nama_plat ?: ($arch?->nama_plat ?: '-');
            $lokasiRak = $proc?->lokasi_simpan_plate ?: ($arch?->lokasi_rak ?: '-');
            $kodeArsip = $arch?->kode_arsip ?: '-';

            $schema[] = Forms\Components\Section::make('Persetujuan Pengambilan Plate Cetak (Rak Pra Cetak)')
                ->icon('heroicon-o-cpu-chip')
                ->description("Plate: {$namaPlat} | Arsip: {$kodeArsip} | Lokasi: {$lokasiRak} | Qty: {$record->plate_qty_requested} Lembar")
                ->schema([
                    Forms\Components\Toggle::make('plate_approved')
                        ->label('Setujui Pengeluaran Plate ke Divisi Printing')
                        ->default(true)
                        ->helperText('Jika disetujui, Gudang dapat langsung memproses serah terima plate di menu Pengeluaran Material.'),
                ]);
        }

        foreach ($record->items as $index => $item) {
            $stock = $stocksByItem->get($item->item_id);

            $schema[] = self::itemGrid(
                $item,
                $index,
                $stock,
                $taxLabel
            );

        }

        return $schema;
    }

        /*
    |--------------------------------------------------------------------------
    | Item Grid
    |--------------------------------------------------------------------------
    */

    protected static function itemGrid($item, int $index, ?MaterialStock $stock = null, string $taxLabel = 'PPN'): Forms\Components\Grid
    {
        $available = (float) ($stock?->available ?? 0);
        $onHand = (float) ($stock?->on_hand ?? 0);

        return Forms\Components\Grid::make(5)
            ->schema([

                Forms\Components\Placeholder::make("item{$index}")
                    ->label('Material')
                    ->content(
                        $item->item?->nama_master_item ?? '-'
                    ),

                Forms\Components\Placeholder::make("stock{$index}")
                    ->label("Stok Bebas ({$taxLabel})")
                    ->content(
                        number_format($available, 2, ',', '.') . ' (Fisik: ' . number_format($onHand, 2, ',', '.') . ')'
                    ),

                Forms\Components\TextInput::make(
                    "items.{$index}.qty_request"
                )
                    ->label('Request')
                    ->disabled()
                    ->default($item->qty_request),

                Forms\Components\TextInput::make(
                    "items.{$index}.qty_approved"
                )
                    ->label('Approve')
                    ->numeric()
                    ->required()
                    ->default($item->qty_request)
                    ->minValue(0)
                    ->maxValue($item->qty_request),

                Forms\Components\Placeholder::make("satuan{$index}")
                    ->label('Satuan')
                    ->content(
                        $item->satuan
                    ),

            ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Approve
    |--------------------------------------------------------------------------
    */

    protected static function approve(
        ImrPrinting $record,
        array $data
    ): void
    {

        try {

            app(IMRPrintingService::class)
                ->approve(
                    $record,
                    $data
                );

            Notification::make()

                ->title('IMR berhasil diapprove.')

                ->success()

                ->send();

        } catch (\Throwable $e) {

            Notification::make()

                ->title('Approve gagal')

                ->body($e->getMessage())

                ->danger()

                ->persistent()

                ->send();

        }
    }

}