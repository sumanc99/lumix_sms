<?php

namespace App\Filament\Resources\Students\Tables;

use App\Filament\Resources\Concerns\ProgrammeMismatchWarning;
use App\Models\Student;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withProgrammeTypes())
            ->columns([
                TextColumn::make('matric_number')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Email address')
                    ->searchable(),
                TextColumn::make('academic_status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Student::ACADEMIC_STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => $state === Student::ACTIVE ? 'success' : 'gray'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                ProgrammeMismatchWarning::column("This student's level is set up for the other programme (Degree or Diploma) than their department."),
            ])
            ->filters([
                SelectFilter::make('academic_status')
                    ->label('Status')
                    ->options(Student::ACADEMIC_STATUSES),
                ProgrammeMismatchWarning::filter(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // the policy keeps students with results; those are skipped and counted in the notification
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }
}
