<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="flex items-center justify-end gap-3">
            <x-filament::button type="submit" color="primary" icon="heroicon-o-check">
                Simpan Pengaturan Tarif
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
