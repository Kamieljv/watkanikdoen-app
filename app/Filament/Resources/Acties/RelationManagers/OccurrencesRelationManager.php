<?php

namespace App\Filament\Resources\Acties\RelationManagers;

use App\Models\Actie;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The upcoming dates of a recurring actie, where a single date can be cancelled.
 * Dates are generated from the rule (App\Services\ActieOccurrenceSync), so they cannot be added or removed here.
 */
class OccurrencesRelationManager extends RelationManager
{
    protected static string $relationship = 'occurrences';

    protected static ?string $title = 'Data';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Actie && $ownerRecord->isRecurring();
    }

    public function isReadOnly(): bool
    {
        // Cancelling a date is allowed, also on the edit page's read-only state
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->where('ends_at', '>', now()))
            ->defaultSort('starts_at')
            ->description('De komende data, volgens de herhaling. Zet "Gaat niet door" aan om één datum over te slaan.')
            ->columns([
                TextColumn::make('starts_at')
                    ->label('Begin')
                    ->dateTime('D j M Y, H:i'),
                TextColumn::make('ends_at')
                    ->label('Einde')
                    ->dateTime('D j M Y, H:i'),
                ToggleColumn::make('cancelled')
                    ->label('Gaat niet door'),
            ])
            ->paginated([10, 25, 50]);
    }
}
