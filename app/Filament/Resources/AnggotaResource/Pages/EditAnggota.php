<?php

namespace App\Filament\Resources\AnggotaResource\Pages;

use App\Filament\Resources\AnggotaResource;
use App\Filament\Support\ProtectedDeleteAction;
use App\Models\Anggota;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditAnggota extends EditRecord
{
    protected static string $resource = AnggotaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ProtectedDeleteAction::configure(
                Actions\DeleteAction::make(),
                fn (Anggota $record): bool => $record->hasActiveLoanObligations(),
                'Anggota Tidak Dapat Dihapus',
                fn (Anggota $record): string => "Anggota \"{$record->nama}\" tidak dapat dihapus karena masih memiliki tanggungan booking atau peminjaman buku aktif. Selesaikan transaksi peminjaman terlebih dahulu.",
                'Hapus Anggota',
                'Apakah kamu yakin ingin menghapus data anggota ini?',
            ),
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
