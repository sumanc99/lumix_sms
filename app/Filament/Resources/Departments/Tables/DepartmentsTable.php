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
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                TextColumn::make('progressionPath.name')
                    ->label('Progression path')
                    ->badge()
                    ->default('Not set')
                    ->color(fn (string $state): string => $state === 'Not set' ? 'danger' : 'gray'),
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
                Filter::make('without_path')
                    ->label('No progression path')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNull('progression_path_id')),
            ])
            ->recordActions([
                Action::make('studentsByLevel')
                    ->label('Students by level')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->authorize('view')
                    ->modalHeading(fn (Department $record): string => "{$record->labelWithProgramme()} — students by level")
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
                    ->modalDescription('Registers every student of this department for their department\'s core courses at their level, in both semesters of the current academic year - already approved, no separate review step. Electives are not included on a new list; students choose those themselves. Safe to run again after adding a core course: already-approved students get the new course too. A student whose list is already submitted and awaiting review has that whole list approved outright instead.')
                    ->action(function (Department $record): void {
                        $current = AcademicSession::currentFor(auth()->user()->school_id);

                        if (! $current) {
                            Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                            return;
                        }

                        $totals = ['students' => 0, 'courses' => 0];

                        foreach (array_filter([$current, $current->siblingSemester()]) as $session) {
                            foreach (CourseRegistrationSubmission::allocateAndApproveForDepartment($record, $session, auth()->user()) as $key => $value) {
                                $totals[$key] += $value;
                            }
                        }

                        Notification::make()->success()
                            ->title("{$totals['courses']} course(s) allocated and approved for {$totals['students']} student(s)")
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
