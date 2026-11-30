<?php

namespace App\Filament\Resources\BookResource\Pages;

use App\Filament\Resources\BookResource;
use App\Filament\Support\ProtectedDeleteAction;
use App\Models\Book;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBook extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ProtectedDeleteAction::configure(
                Actions\DeleteAction::make(),
                fn (Book $record): bool => $record->hasActiveLoanObligations(),
                'Buku Tidak Dapat Dihapus',
                fn (Book $record): string => "Buku \"{$record->judul}\" tidak dapat dihapus karena masih dalam status peminjaman atau booking aktif. Selesaikan pengembalian atau pembatalan terlebih dahulu.",
                'Hapus Buku',
                'Apakah kamu yakin ingin menghapus buku ini?',
            ),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
