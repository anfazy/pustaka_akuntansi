<?php

namespace App\Filament\Resources\BookResource\Pages;

use App\Filament\Resources\BookResource;
use App\Models\Book;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditBook extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->disabled(fn (Book $record): bool => $record->activeLoans()->exists())
                ->tooltip(fn (Book $record): ?string => $record->activeLoans()->exists() ? 'Buku sedang dipinjam dan tidak dapat dihapus' : null)
                ->before(function (Actions\DeleteAction $action, Book $record): void {
                    if ($record->activeLoans()->exists()) {
                        Notification::make()
                            ->title('Buku Sedang Dipinjam')
                            ->body("Buku \"{$record->judul}\" tidak dapat dihapus karena masih dalam status peminjaman aktif.")
                            ->danger()
                            ->send();

                        $action->cancel();
                    }
                }),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
