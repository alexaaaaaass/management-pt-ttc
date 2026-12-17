<?php

namespace App\Filament\Admin\Resources\PoBillingResource\Pages;

use App\Filament\Admin\Resources\PoBillingResource;
use App\Models\PoBilling;
use App\Services\Finance\PoBillingService;
use App\Support\MoneyHelper;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EditPoBilling extends EditRecord
{
    protected static string $resource = PoBillingResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->record->loadMissing(['supplier', 'purchaseOrder.supplier', 'subcountIn.supplier', 'subcountOut.supplier', 'items']);

        $data['source_type'] = $this->record->isVendorJasa()
            ? PoBilling::SOURCE_VENDOR_JASA
            : ($this->record->isSubcount()
                ? PoBilling::SOURCE_SUBCOUNT_IN
                : PoBilling::SOURCE_PO_LPB);

        $data['supplier_name_display'] = $this->record->supplier?->nama_supplier
            ?? $this->record->purchaseOrder?->supplier?->nama_supplier
            ?? $this->record->subcountIn?->resolved_supplier?->nama_supplier
            ?? '-';

        $ppnRate = $this->record->ppn_rate;
        if ($ppnRate === null) {
            $ppnRate = ($this->record->isSubcount() || $this->record->isVendorJasa())
                ? ((float) $this->record->ppn > 0 ? 11.0 : 0.0)
                : ((float) ($this->record->purchaseOrder?->ppn ?? 11.0));
        }
        $data['ppn_rate'] = (string) ((int) round((float) $ppnRate));
        $data['pph23_rate'] = (string) ((int) round((float) ($this->record->pph23_rate ?? 0)));
        $data['pph23'] = MoneyHelper::format((float) ($this->record->pph23 ?? 0), 2) ?? '0';

        $items = [];
        foreach ($this->record->items as $item) {
            $items[(string) Str::uuid()] = [
                'item_id'             => $item->item_id,
                'subcount_in_item_id' => $item->subcount_in_item_id,
                'spk_id'              => $item->spk_id,
                'finish_good_item_id' => $item->finish_good_item_id,
                'item_name'           => $item->item_name,
                'qty'                 => MoneyHelper::format((float) $item->qty, 2) ?? '0',
                'harga'               => MoneyHelper::format((float) $item->harga, 2) ?? '0',
                'diskon'              => $item->diskon,
                'subtotal'            => MoneyHelper::format((float) $item->subtotal, 2) ?? '0',
            ];
        }
        $data['items'] = $items;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(PoBillingService::class)->updateBilling($record, $data);
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->implode(' | ');
            Notification::make()
                ->title('Gagal Memperbarui Tagihan')
                ->body($msg)
                ->danger()
                ->send();

            $this->halt();
            throw $e;
        } catch (\Exception $e) {
            Notification::make()
                ->title('Terjadi Kesalahan')
                ->body($e->getMessage())
                ->danger()
                ->send();

            $this->halt();
            throw $e;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->hidden(fn ($record) => ! app(PoBillingService::class)->canDelete($record))
                ->using(fn ($record) => app(PoBillingService::class)->deleteBilling($record)),
        ];
    }
}
