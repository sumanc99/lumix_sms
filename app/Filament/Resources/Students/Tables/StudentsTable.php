<?php

namespace App\Filament\Resources\Students\Tables;

use App\Filament\Resources\Concerns\ChangesStudentElective;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Student;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class StudentsTable
{
    use ChangesStudentElective;

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('matric_number')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Email address')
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
                EditAction::make(),
                static::changeElectiveAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('addElective')
                        ->label('Add elective')
                        ->icon(Heroicon::OutlinedPlusCircle)
                        ->color('gray')
                        ->schema([
                            Select::make('course_id')
                                ->label('Elective')
                                ->options(fn (): array => Course::query()
                                    ->where('school_id', auth()->user()->school_id)
                                    ->where('is_elective', true)
                                    ->orderBy('code')
                                    ->get()
                                    ->mapWithKeys(fn (Course $course): array => [$course->id => "{$course->code} — {$course->title}"])
                                    ->all())
                                ->searchable()
                                ->required()
                                ->helperText('Only students this elective is actually open to (level, department/faculty) are registered; the rest are skipped and reported.'),
                        ])
                        ->requiresConfirmation()
                        ->modalDescription('Registers the selected students for this elective, already approved - no self-service submission needed.')
                        ->action(function (Collection $records, array $data): void {
                            $course = Course::find($data['course_id']);
                            $session = AcademicSession::currentFor(auth()->user()->school_id);

                            if (! $course || ! $session) {
                                Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                                return;
                            }

                            $added = 0;
                            $skipped = 0;

                            $records->each(function (Student $student) use ($course, $session, &$added, &$skipped): void {
                                $submission = CourseRegistrationSubmission::forStudent($student, $session);

                                if ($submission->addApprovedElective($course, auth()->user())) {
                                    $added++;
                                } else {
                                    $skipped++;
                                }
                            });

                            $notification = Notification::make()
                                ->title("{$added} student(s) registered for {$course->code}".($skipped > 0 ? ", {$skipped} skipped (not eligible or already registered)" : ''));

                            $skipped > 0 ? $notification->warning() : $notification->success();

                            $notification->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
