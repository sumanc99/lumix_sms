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
                //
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
                Action::make('allocateCourses')
                    ->label('Allocate core courses')
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->authorize('view')
                    ->requiresConfirmation()
                    ->modalDescription('Adds each student\'s core courses (their level, this department) to their draft course list for the current session. Lists already submitted or approved are not changed.')
                    ->action(function (Department $record): void {
                        $session = AcademicSession::currentFor(auth()->user()->school_id);

                        if (! $session) {
                            Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                            return;
                        }

                        $result = CourseRegistrationSubmission::allocateForDepartment($record, $session);

                        Notification::make()->success()
                            ->title("{$result['courses']} course(s) allocated to {$result['students']} student(s)")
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
