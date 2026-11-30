<?php

namespace App\Filament\Resources\AnggotaResource\Pages;

use App\Filament\Resources\AnggotaResource;
use App\Models\Anggota;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditAnggota extends EditRecord
{
    protected static string $resource = AnggotaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->label('Hapus')
                ->disabled(fn (Anggota $record): bool => $record->hasActiveLoanObligations())
                ->tooltip(fn (Anggota $record): ?string => $record->hasActiveLoanObligations() ? 'Anggota masih memiliki tanggungan peminjaman aktif dan tidak dapat dihapus' : null)
                ->before(function (Actions\DeleteAction $action, Anggota $record): void {
                    if ($record->hasActiveLoanObligations()) {
                        Notification::make()
                            ->title('Anggota Masih Memiliki Tanggungan')
                            ->body("Anggota \"{$record->nama}\" tidak dapat dihapus karena masih memiliki tanggungan booking atau peminjaman buku aktif.")
                            ->danger()
                            ->send();

                        $action->cancel();
                    }
                }),
        ];
    }

    // Mengubah tombol "Save changes" menjadi "Simpan Perubahan"
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->label('Simpan Perubahan');
    }

    // Mengubah tombol "Cancel" menjadi "Batal"
    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()
            ->label('Batal');
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
