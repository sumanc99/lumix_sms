<?php

namespace App\Filament\Resources\Levels\Tables;

use App\Models\Level;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LevelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('code')
                    ->searchable(),
                TextColumn::make('programme_type')
                    ->label('Programme')
                    ->badge()
                    // an empty type still shows, as a warning badge
                    ->default('none')
                    ->formatStateUsing(fn (?string $state): string => Level::PROGRAMME_TYPES[$state] ?? 'Not set')
                    ->color(fn (?string $state): string => match ($state) {
                        'degree' => 'info',
                        'diploma' => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('sort_order')
                    ->label('Order')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('programme_type')
                    ->label('Programme')
                    ->options(Level::PROGRAMME_TYPES + ['none' => 'Not set'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'none' => $query->whereNull('programme_type'),
                        default => $query->where('programme_type', $data['value']),
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->before(fn (DeleteAction $action, Level $record) => self::haltIfInUse($record, $action)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action): void {
                            $action->getRecords()->each(fn (Level $record) => self::haltIfInUse($record, $action));
                        }),
                ]),
            ]);
    }

    /**
     * A level that students, courses, registrations or paths still use cannot be
     * deleted, otherwise they would be left with a level that no longer exists.
     */
    public static function haltIfInUse(Level $level, DeleteAction|DeleteBulkAction $action): void
    {
        if (! $level->isInUse()) {
            return;
        }

        Notification::make()
            ->danger()
            ->title('Cannot delete '.$level->name)
            ->body('Students, courses, course registrations or progression paths still use this level.')
            ->send();

        $action->cancel();
    }
}
