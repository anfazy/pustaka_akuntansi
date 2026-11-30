<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Resources\CategoryResource;
use App\Filament\Support\ProtectedDeleteAction;
use App\Models\Category;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ProtectedDeleteAction::configure(
                Actions\DeleteAction::make(),
                fn (Category $record): bool => $record->books()->exists(),
                'Kategori Tidak Dapat Dihapus',
                fn (Category $record): string => "Kategori \"{$record->nama}\" tidak dapat dihapus karena masih digunakan oleh buku yang terdaftar.",
                'Hapus Kategori',
                'Apakah kamu yakin ingin menghapus kategori ini?',
            ),
        ];
    }
}
