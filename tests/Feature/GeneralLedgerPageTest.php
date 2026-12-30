<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\LaporanLabaRugi;
use App\Filament\Admin\Resources\CoaLedgerResource\Pages\ListCoaLedgers;
use App\Models\CoaMovement;
use App\Models\MasterCOA;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class GeneralLedgerPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::query()->first() ?? User::factory()->create();
        $this->actingAs($user);
    }

    public function test_general_ledger_renders_clean_ui_and_accessibility_semantics(): void
    {
        Livewire::test(ListCoaLedgers::class)
            ->assertOk()
            ->assertSeeHtml('aria-label="Sub-menu Laporan Keuangan"')
            ->assertSeeHtml('aria-current="page"')
            ->assertSeeHtml('role="tablist"')
            ->assertSeeHtml('role="tab"')
            ->assertSeeHtml('role="tabpanel"')
            ->assertSeeHtml('wire:loading.flex')
            ->assertDontSeeHtml('gl-dot')
            ->assertDontSeeHtml('#a78bfa')
            ->assertDontSeeHtml('#7c3aed')
            ->assertDontSeeHtml('#0284c7')
            ->assertDontSeeHtml('&larr;');

        Livewire::test(LaporanLabaRugi::class)
            ->assertOk()
            ->assertSeeHtml('aria-label="Sub-menu Laporan Keuangan"')
            ->assertSeeHtml('aria-current="page"');
    }

    public function test_general_ledger_interactive_controls_filters_error_and_empty_states(): void
    {
        $coa = MasterCOA::query()
            ->whereIn('id', CoaMovement::query()->select('coa_id')->distinct())
            ->first();

        $component = Livewire::test(ListCoaLedgers::class)
            ->call('toggleSummaryCards')
            ->assertSet('showSummaryCards', true)
            ->assertSeeHtml('gl-kpi is-primary')
            ->call('toggleFilterPanel', 'periode')
            ->assertSeeHtml('for="gl-start-date"')
            ->assertSeeHtml('for="gl-end-date"')
            ->assertSeeHtml('aria-label="Tutup panel filter"')
            ->assertSeeHtml('keydown.escape.window')
            ->set('startDate', '2026-12-31')
            ->set('endDate', '2026-01-01')
            ->assertSeeHtml('role="alert"')
            ->assertSee('Rentang periode tidak valid')
            ->call('resetFilters')
            ->assertDontSee('Rentang periode tidak valid')
            ->call('setActiveView', 'mutations')
            ->assertSet('activeView', 'mutations')
            ->set('searchQuery', 'NO_MATCHING_TX_TOKEN_999999')
            ->assertSee('Tidak ada mutasi jurnal yang cocok')
            ->assertSee('Reset Semua Filter')
            ->call('resetFilters')
            ->assertSet('searchQuery', '');

        if ($coa) {
            $component
                ->call('filterByAccount', $coa->id)
                ->assertSet('activeView', 'mutations')
                ->assertSet('showSummaryCards', true)
                ->assertSee('Buku Besar: ' . trim((string) $coa->kode_akun))
                ->assertSee('Semua Akun')
                ->call('clearAccountFilter')
                ->assertSet('selectedCoaId', '')
                ->assertSet('activeView', 'summary');
        }
    }
}
