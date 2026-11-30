<?php

namespace App\Filament\Resources\AnggotaResource\Pages;

use App\Filament\Resources\AnggotaResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateAnggota extends CreateRecord
{
    protected static string $resource = AnggotaResource::class;

    // Mengubah judul halaman utama menjadi "Tambah Anggota"
    public function getTitle(): string
    {
        return 'Tambah Anggota';
    }

    // Mengubah teks navigasi kecil (breadcrumb) dari "Create" menjadi "Tambah"
    public function getBreadcrumb(): string
    {
        return 'Tambah';
    }

    // Mengubah teks tombol utama menjadi "Simpan"
    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label('Simpan');
    }

    // Mengubah teks tombol kedua menjadi "Simpan & Buat Lagi"
    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()
            ->label('Simpan & Buat Lagi');
    }

    // Mengubah teks tombol batal menjadi "Batal"
    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()
            ->label('Batal');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = $data['status'] ?? 'active';
        $data['email_verified_at'] = $data['email_verified_at'] ?? now();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
