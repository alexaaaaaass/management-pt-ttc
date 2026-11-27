<x-filament-panels::page>
    <form wire:submit="save" class="space-y-5">
        {{ $this->form }}

        <div class="flex items-center justify-end pt-2">
            <x-filament::button type="submit" icon="heroicon-o-check">
                Simpan Pengaturan
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
