<?php

namespace App\Filament\Resources\ResultCompilations\RelationManagers;

use App\Actions\Results\GenerateStudentRecord;
use App\Filament\Resources\ScoreAdjustments\ScoreAdjustmentResource;
use App\Models\CumulativeRestatement;
use App\Models\SemesterResult;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every student's semester and cumulative results in a batch; their course
 * results open from each row.
 */
class SemesterResultsRelationManager extends RelationManager
{
    protected static string $relationship = 'semesterResults';

    protected static ?string $title = 'Students';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $point = fn (mixed $state): string => $state === null ? '—' : number_format((float) $state, 2);

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('student'))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy(Student::query()->select('matric_number')->whereColumn('students.id', 'semester_results.student_id')))
            ->columns([
                TextColumn::make('student.name')->label('Student')->description(fn (SemesterResult $record): string => $record->student->matric_number)->searchable(['name', 'matric_number']),
                ColumnGroup::make('This semester', [
                    TextColumn::make('tcr')->label('TCR')->alignEnd(),
                    TextColumn::make('tce')->label('TCE')->alignEnd(),
                    TextColumn::make('tcf')->label('TCF')->alignEnd(),
                    TextColumn::make('tgp')->label('TGP')->formatStateUsing($point)->alignEnd(),
                    TextColumn::make('gpa')->label('GPA')->formatStateUsing($point)->weight('bold')->alignEnd(),
                ])->alignment('center'),
                ColumnGroup::make('Cumulative', [
                    TextColumn::make('ctcr')->label('CTCR')->alignEnd(),
                    TextColumn::make('ctce')->label('CTCE')->alignEnd(),
                    TextColumn::make('ctgp')->label('CTGP')->formatStateUsing($point)->alignEnd(),
                    TextColumn::make('cgpa')->label('CGPA')->formatStateUsing($point)->weight('bold')->alignEnd(),
                ])->alignment('center'),
                TextColumn::make('standing')->badge()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('record')
                    ->label('Record')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('gray')
                    ->tooltip('The student\'s cumulative academic record (PDF)')
                    ->action(fn (SemesterResult $record): StreamedResponse => response()->streamDownload(
                        fn () => print (app(GenerateStudentRecord::class)->pdf($record->student)->output()),
                        GenerateStudentRecord::fileName($record->student),
                        ['Content-Type' => 'application/pdf'],
                    )),
                ViewAction::make()
                    ->label('Courses')
                    ->modalHeading(fn (SemesterResult $record): string => "{$record->student->name} ({$record->student->matric_number})")
                    ->modalWidth('5xl')
                    ->schema(fn (): array => [
                        Grid::make(['default' => 3, 'md' => 6])->schema([
                            TextEntry::make('tcr')->label('TCR'),
                            TextEntry::make('tce')->label('TCE'),
                            TextEntry::make('gpa')->label('GPA')->formatStateUsing($point),
                            TextEntry::make('ctcr')->label('CTCR'),
                            TextEntry::make('ctce')->label('CTCE'),
                            TextEntry::make('cgpa')->label('CGPA')->formatStateUsing($point),
                        ]),
                        RepeatableEntry::make('courseResults')
                            ->label('Courses')
                            ->table([
                                TableColumn::make('Course'), TableColumn::make('Units'), TableColumn::make('Score'),
                                TableColumn::make('Grade'), TableColumn::make('Grade point'), TableColumn::make('Notes'),
                            ])
                            ->schema([
                                TextEntry::make('course_code')->weight('semibold')->helperText(fn ($record): string => $record->course_title),
                                TextEntry::make('credit_units'),
                                TextEntry::make('total_score')->formatStateUsing(fn ($state, $record): string => number_format((float) $state, 2).((float) $record->rounded_score !== (float) $state ? ' → '.number_format((float) $record->rounded_score, 0) : '')),
                                TextEntry::make('grade')->badge()->color(fn ($record): string => $record->is_pass ? 'success' : 'danger'),
                                TextEntry::make('grade_point')->formatStateUsing($point),
                                TextEntry::make('notes')->state(fn ($record): array => array_values(array_filter([
                                    $record->is_carryover ? 'Carryover' : null,
                                    $record->is_elective ? 'Elective' : null,
                                    $record->missing_marks > 0 ? "{$record->missing_marks} missing mark(s) counted as 0" : null,
                                    (float) $record->moderation !== 0.0 ? 'Moderated '.ScoreAdjustmentResource::signed((string) $record->moderation).' (in the score)' : null,
                                ])))->badge()->color('gray')->placeholder('—'),
                            ]),
                        RepeatableEntry::make('restatements')
                            ->label('Cumulative figures restated')
                            ->visible(fn (SemesterResult $record): bool => $record->restatements()->exists())
                            ->table([TableColumn::make('When'), TableColumn::make('Why'), TableColumn::make('CTCR'), TableColumn::make('CGPA'), TableColumn::make('By')])
                            ->schema([
                                TextEntry::make('restated_at')->dateTime('j M Y, H:i'),
                                TextEntry::make('cause')->formatStateUsing(fn (string $state, $record): string => (CumulativeRestatement::CAUSES[$state] ?? $state).($record->note ? " — {$record->note}" : '')),
                                TextEntry::make('new_ctcr')->formatStateUsing(fn ($state, $record): string => "{$record->old_ctcr} → {$state}"),
                                TextEntry::make('new_cgpa')->formatStateUsing(fn ($state, $record): string => $point($record->old_cgpa).' → '.$point($state)),
                                TextEntry::make('by'),
                            ]),
                    ]),
            ]);
    }
}
