<?php

namespace App\Filament\Resources\Departments\Tables;

use App\Models\AcademicSession;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DepartmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('code')
                    ->searchable(),
                TextColumn::make('programme_type')
                    ->label('Programme')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Department::PROGRAMME_TYPES[$state] ?? 'Not set')
                    ->color(fn (?string $state): string => match ($state) {
                        'degree' => 'info',
                        'diploma' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('hod.name')
                    ->searchable(),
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
                    ->options(Department::PROGRAMME_TYPES),
            ])
            ->recordActions([
                Action::make('studentsByLevel')
                    ->label('Students by level')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->authorize('view')
                    ->modalHeading(fn (Department $record): string => "{$record->name} — students by level")
                    ->modalWidth('md')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalContent(fn (Department $record) => view(
                        'filament.resources.departments.student-level-counts',
                        ['levels' => $record->studentCountsByLevel((int) auth()->user()->school_id)],
                    )),
                Action::make('allocateAndApproveCourses')
                    ->label('Allocate & approve courses')
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->authorize('view')
                    ->requiresConfirmation()
                    ->modalDescription('Registers every student of this department for their department\'s core courses at their level this semester - already approved, no separate review step. Electives are not included; students choose those themselves. Safe to run again after adding a core course: already-approved students get the new course too. Students with a list submitted and awaiting review are not changed.')
                    ->action(function (Department $record): void {
                        $session = AcademicSession::currentFor(auth()->user()->school_id);

                        if (! $session) {
                            Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                            return;
                        }

                        $result = CourseRegistrationSubmission::allocateAndApproveForDepartment($record, $session, auth()->user());

                        Notification::make()->success()
                            ->title("{$result['courses']} course(s) allocated and approved for {$result['students']} student(s)")
                            ->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
