<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\ApprovalFormResource\Pages\CreateApprovalForm;
use App\Filament\Admin\Resources\ApprovalFormResource\Pages\EditApprovalForm;
use App\Models\ApprovalForm;
use App\Models\Customer;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class ApprovalFormRepeaterDeleteTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::query()->first() ?? User::factory()->create();
        $this->actingAs($user);
    }

    public function test_create_approval_form_renders_mask_repeater_guard_and_deletes_item_cleanly(): void
    {
        $customer = Customer::query()->first();
        $this->assertNotNull($customer, 'Customer fixture harus tersedia di DB lokal.');

        $this->get('/admin/approval-forms/create')
            ->assertOk()
            ->assertSee('__ttcMaskRepeaterGuardInstalled', false);

        $livewire = Livewire::test(CreateApprovalForm::class);
        $initialItems = $livewire->get('data.items');
        $firstKey = array_key_first($initialItems);

        $livewire
            ->set('data.customer_id', $customer->id)
            ->set('data.form_no', 'AF-TEST-DEL-' . uniqid())
            ->set('data.order_id', 'OR-TEST-DEL-' . uniqid())
            ->set('data.tanggal', '2026-12-29')
            ->set("data.items.{$firstKey}.item_name", 'Etiket Uji Repeater 1')
            ->set("data.items.{$firstKey}.qty", '10,000')
            ->callFormComponentAction('items', 'add');

        $afterAdd = $livewire->get('data.items');
        $this->assertCount(2, $afterAdd);

        $keys = array_keys($afterAdd);
        $secondKey = end($keys);

        $livewire
            ->callFormComponentAction('items', 'delete', arguments: ['item' => $secondKey]);

        $afterDelete = $livewire->get('data.items');
        $this->assertCount(1, $afterDelete);
        $this->assertArrayNotHasKey($secondKey, $afterDelete);

        $livewire
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_edit_approval_form_deletes_existing_item_without_resurrection(): void
    {
        $customer = Customer::query()->first();
        $this->assertNotNull($customer);

        $af = ApprovalForm::create([
            'customer_id' => $customer->id,
            'form_no'     => 'AF-EDIT-DEL-' . uniqid(),
            'order_id'    => 'OR-EDIT-DEL-' . uniqid(),
            'tanggal'     => '2026-12-29',
            'status'      => 'draft',
        ]);

        $item1 = $af->items()->create([
            'item_name' => 'Item Tetap',
            'qty'       => 5000,
        ]);

        $item2 = $af->items()->create([
            'item_name' => 'Item Dihapus',
            'qty'       => 3000,
        ]);

        Livewire::test(EditApprovalForm::class, ['record' => $af->getRouteKey()])
            ->callFormComponentAction('items', 'delete', arguments: ['item' => "record-{$item2->id}"])
            ->call('save')
            ->assertHasNoFormErrors();

        $af->refresh();
        $this->assertCount(1, $af->items);
        $this->assertSame($item1->id, $af->items->first()->id);
    }
}
