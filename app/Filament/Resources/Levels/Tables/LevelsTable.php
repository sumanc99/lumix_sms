<?php

namespace App\Filament\Resources\Levels\Tables;

use App\Models\Level;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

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
                //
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
     * A level that students or courses still use cannot be deleted, otherwise
     * they would be left with a level that no longer exists.
     */
    public static function haltIfInUse(Level $level, DeleteAction|DeleteBulkAction $action): void
    {
        if (! $level->isInUse()) {
            return;
        }

        Notification::make()
            ->danger()
            ->title('Cannot delete '.$level->name)
            ->body('Students or courses are still assigned to this level.')
            ->send();

        $action->cancel();
    }
}
