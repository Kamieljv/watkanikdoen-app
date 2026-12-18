<?php

namespace App\Filament\Pages;

use App\Services\OrphanedFileCleanup;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use MWGuerra\FileManager\Filament\Pages\FileManager as BaseFileManager;
use MWGuerra\FileManager\Services\AuthorizationService;

/**
 * The file manager page of mwguerra/filemanager, with a button to delete files
 * that are not linked to any model (the same as files:delete-orphans).
 */
class FileManager extends BaseFileManager
{
    protected function getHeaderActions(): array
    {
        return [
            Action::make('deleteOrphanedFiles')
                ->label('Ongekoppelde bestanden verwijderen')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Er zijn ' . app(OrphanedFileCleanup::class)->orphanQuery()->count()
                    . ' bestanden die aan geen enkel item gekoppeld zijn. '
                    . 'Deze worden samen met hun afgeleide versies (kleine card-versies) verwijderd.')
                ->action(function () {
                    ['deleted' => $deleted, 'freed' => $freed] = app(OrphanedFileCleanup::class)->deleteOrphans();

                    Notification::make()
                        ->title('Ongekoppelde bestanden verwijderd')
                        ->body($deleted . ' bestand(en) verwijderd, ' . number_format($freed / 1024, 1) . ' KiB vrijgemaakt.')
                        ->success()
                        ->send();

                    $this->dispatch('filemanager-folder-changed');
                })
                ->visible(fn () => app(AuthorizationService::class)->canDeleteAny()
                    && app(OrphanedFileCleanup::class)->orphanQuery()->exists()),
        ];
    }
}
