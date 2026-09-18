<?php

namespace App\Filament\Resources\AcademicSessions\Tables;

use App\Models\AcademicSession;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AcademicSessionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('semester')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst((string) $state)),
                TextColumn::make('starts_on')
                    ->date()
                    ->sortable(),
                TextColumn::make('ends_on')
                    ->date(),
                IconColumn::make('is_current')
                    ->label('Current')
                    ->boolean(),
            ])
            ->recordActions([
                Action::make('copyLecturers')
                    ->label('Copy lecturers from…')
                    ->icon(Heroicon::OutlinedDocumentDuplicate)
                    ->authorize('update')
                    ->schema([
                        Select::make('from')
                            ->label('Copy course lecturers from session')
                            ->required()
                            ->options(fn (AcademicSession $record): array => AcademicSession::query()
                                ->where('school_id', auth()->user()->school_id)
                                ->whereKeyNot($record->getKey())
                                ->orderByDesc('starts_on')
                                ->pluck('name', 'id')
                                ->all())
                            ->helperText('Saves re-assigning every course when a new semester starts. Existing assignments are kept.'),
                    ])
                    ->action(function (AcademicSession $record, array $data): void {
                        $from = AcademicSession::query()
                            ->where('school_id', auth()->user()->school_id)
                            ->findOrFail($data['from']);

                        $added = $record->copyLecturersFrom($from);

                        Notification::make()->success()->title("{$added} lecturer assignment(s) copied")->send();
                    }),
                EditAction::make(),
                // Deleting a session would also delete every registration made in it.
                DeleteAction::make()
                    ->hidden(fn (AcademicSession $record): bool => $record->courseRegistrations()->exists()),
            ]);
    }
}
