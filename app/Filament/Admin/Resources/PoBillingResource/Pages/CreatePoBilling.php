<?php

namespace App\Filament\Admin\Resources\PoBillingResource\Pages;

use App\Filament\Admin\Resources\PoBillingResource;
use App\Models\PoBilling;
use App\Models\SubcountIn;
use App\Services\Finance\PoBillingService;
use App\Support\MoneyHelper;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreatePoBilling extends CreateRecord
{
    protected static string $resource = PoBillingResource::class;

    protected function afterFill(): void
    {
        $sourceType = request()->query('source_type');
        $subcountInId = request()->query('subcount_in_id');

        if ($sourceType !== PoBilling::SOURCE_SUBCOUNT_IN && ! $subcountInId) {
            return;
        }

        $data = array_merge($this->form->getRawState(), [
            'source_type' => PoBilling::SOURCE_SUBCOUNT_IN,
            'ppn_rate'    => '0',
            'pph23_rate'  => '2',
            'ppn'         => '0',
            'ongkir'      => '0',
            'dp'          => '0',
        ]);

        if ($subcountInId) {
            $subcountIn = SubcountIn::with([
                'supplier',
                'subcountOut.supplier',
                'subcountOut.items',
                'items.spk.salesOrder',
                'items.finishGoodItem',
                'items.itemHasil',
                'items.itemAsal',
            ])->find((int) $subcountInId);

            if ($subcountIn && ! $subcountIn->poBilling()->exists()) {
                $draftItems = app(PoBillingService::class)->buildSubcountDraftItems($subcountIn);
                $keyed = [];
                $dpp = 0.0;

                foreach ($draftItems as $row) {
                    $dpp += (float) ($row['subtotal'] ?? 0);
                    $keyed[(string) Str::uuid()] = [
                        'item_id'             => $row['item_id'],
                        'subcount_in_item_id' => $row['subcount_in_item_id'],
                        'spk_id'              => $row['spk_id'],
                        'finish_good_item_id' => $row['finish_good_item_id'],
                        'item_name'           => $row['item_name'],
                        'qty'                 => MoneyHelper::format((float) $row['qty'], 2) ?? '0',
                        'harga'               => MoneyHelper::format((float) $row['harga'], 2) ?? '0',
                        'diskon'              => $row['diskon'] ?? 0,
                        'subtotal'            => MoneyHelper::format((float) $row['subtotal'], 2) ?? '0',
                    ];
                }

                $dpp = round($dpp, 2);
                $pph23 = round($dpp * 0.02, 2);
                $grandTotal = max(0.0, round($dpp - $pph23, 2));

                $data['subcount_in_id'] = $subcountIn->id;
                $data['subcount_out_id'] = $subcountIn->resolved_subcount_out?->id;
                $data['supplier_id'] = $subcountIn->resolved_supplier?->id;
                $data['supplier_name_display'] = $subcountIn->resolved_supplier?->nama_supplier ?? '-';
                $data['total_barang'] = MoneyHelper::format($dpp, 2) ?? '0';
                $data['pph23'] = MoneyHelper::format($pph23, 2) ?? '0';
                $data['grand_total'] = MoneyHelper::format($grandTotal, 2) ?? '0';
                $data['items'] = $keyed;
            }
        }

        $this->form->fill($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(PoBillingService::class)->createBilling($data);
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->implode(' | ');
            Notification::make()
                ->title('Gagal Menyimpan Tagihan')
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

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
