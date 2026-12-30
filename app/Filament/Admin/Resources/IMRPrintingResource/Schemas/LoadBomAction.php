<?php

namespace App\Filament\Admin\Resources\IMRPrintingResource\Schemas;

use App\Models\MasterSpk;
use Filament\Forms;

class LoadBomAction
{
    public static function make(): Forms\Components\Actions
    {
        return Forms\Components\Actions::make([

            Forms\Components\Actions\Action::make('loadBom')

                ->label('Load Material IMR')

                ->icon('heroicon-o-arrow-down-tray')

                ->color('success')

                ->action(function ($get, $set) {

                    $spkId = $get('spk_id');

                    if (!$spkId) {
                        return;
                    }

                    $set('imr_items', []);

                    $spk = MasterSpk::with([

                        'salesOrder.itemable.materials.material.satuan',
                        'salesOrder.itemable.materials.satuan',

                        'salesOrder.itemable.materials.departemen',

                    ])->find($spkId);

                    if (
                        !$spk ||
                        !$spk->salesOrder ||
                        !$spk->salesOrder->itemable
                    ) {
                        return;
                    }

                    $items = [];
                    $targetQty = (float) ($spk->order_qty > 0 ? $spk->order_qty : ($spk->salesOrder->qty ?? 0));

                    foreach ($spk->salesOrder->itemable->materials as $bom) {
                        if (! $bom->material) {
                            continue;
                        }

                        $items[] = [
                            'item_id' => $bom->master_item_id,
                            'nama_item' => $bom->material->nama_master_item,
                            'department' => optional($bom->departemen)->nama_departemen,
                            'satuan' => $bom->resolved_satuan_name,
                            'total_pesanan' => round($bom->calculateGrossRequirement($targetQty), 4),
                            'qty_request' => 0,
                            'qty_approved' => 0,
                            'qty_input' => 0,
                            'catatan' => null,
                        ];
                    }

                    $set(
                        'imr_items',
                        $items
                    );

                })

        ]);
    }
}