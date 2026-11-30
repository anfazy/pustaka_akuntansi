<?php

namespace App\Filament\Support;

use Closure;
use Filament\Actions\MountableAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class ProtectedDeleteAction
{
    /**
     * Configure a clickable delete action that displays a warning modal instead of disabling the button.
     *
     * @param  Closure(Model): bool  $isProtected
     * @param  Closure(Model): string  $blockedDescription
     */
    public static function configure(
        MountableAction $action,
        Closure $isProtected,
        string $blockedHeading,
        Closure $blockedDescription,
        string $confirmHeading,
        string $confirmDescription,
    ): MountableAction {
        return $action
            ->label('Hapus')
            ->modalIcon(fn (Model $record): string => $isProtected($record) ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-trash')
            ->modalIconColor(fn (Model $record): string => $isProtected($record) ? 'warning' : 'danger')
            ->modalHeading(fn (Model $record): string => $isProtected($record) ? $blockedHeading : $confirmHeading)
            ->modalDescription(fn (Model $record): string => $isProtected($record) ? $blockedDescription($record) : $confirmDescription)
            ->modalSubmitAction(fn (Model $record, mixed $action): mixed => $isProtected($record) ? false : $action)
            ->modalSubmitActionLabel('Ya, Hapus')
            ->modalCancelActionLabel(fn (Model $record): string => $isProtected($record) ? 'Tutup' : 'Batal')
            ->before(function (MountableAction $action, Model $record) use ($isProtected, $blockedHeading, $blockedDescription): void {
                if ($isProtected($record)) {
                    Notification::make()
                        ->title($blockedHeading)
                        ->body($blockedDescription($record))
                        ->danger()
                        ->send();

                    $action->cancel();
                }
            });
    }

    /**
     * Configure a bulk delete action that skips guarded records and warns the admin.
     *
     * @param  Closure(Model): bool  $isProtected
     */
    public static function configureBulk(
        MountableAction $action,
        Closure $isProtected,
        string $itemNoun,
        string $blockedReason,
        string $confirmHeading,
        string $confirmDescription,
    ): MountableAction {
        return $action
            ->label('Hapus Terpilih')
            ->modalHeading($confirmHeading)
            ->modalDescription($confirmDescription)
            ->modalSubmitActionLabel('Ya, Hapus')
            ->modalCancelActionLabel('Batal')
            ->action(function (Collection $records) use ($isProtected, $itemNoun, $blockedReason): void {
                $deleted = 0;
                $blocked = 0;

                foreach ($records as $record) {
                    if ($isProtected($record)) {
                        $blocked++;

                        continue;
                    }

                    if ($record->delete()) {
                        $deleted++;
                    }
                }

                if ($blocked > 0) {
                    Notification::make()
                        ->title("{$blocked} {$itemNoun} Tidak Dapat Dihapus")
                        ->body("{$itemNoun} {$blockedReason}".($deleted > 0 ? " {$deleted} {$itemNoun} lainnya berhasil dihapus." : ''))
                        ->warning()
                        ->send();
                } else {
                    Notification::make()
                        ->title("{$itemNoun} Berhasil Dihapus")
                        ->body("{$deleted} {$itemNoun} terpilih berhasil dihapus.")
                        ->success()
                        ->send();
                }
            });
    }
}
