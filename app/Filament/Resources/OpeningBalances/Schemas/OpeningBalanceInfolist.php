<?php

namespace App\Filament\Resources\OpeningBalances\Schemas;

use App\Models\Course;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceChange;
use App\Models\OpeningBalanceFailedCourse;
use App\Models\SemesterResult;
use App\Models\User;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * One student's opening balance: whose it is, the figures and the CGPA
 * check, the outstanding courses and what they are linked to, and every
 * change made to it. Shared by the Admin and the Exam Officer's view.
 */
class OpeningBalanceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $point = fn (mixed $value): ?string => $value === null ? null : number_format((float) $value, 2);

        return $schema
            ->columns(1)
            ->components([
                Callout::make('Locked')
                    ->description('The student\'s first Lumix semester has been finalized, so the figures and courses can no longer be edited here. Outstanding courses can still be linked.')
                    ->warning()
                    ->visible(fn (OpeningBalance $record): bool => $record->isLocked()),
                Callout::make('Results are compiled for this student')
                    ->description(fn (OpeningBalance $record): string => 'Any change here restates the cumulative figures (CTCR, CTGP, CGPA) of their '.SemesterResult::query()->where('student_id', $record->student_id)->count().' compiled semester result(s), and is recorded with them. Their semester GPAs don\'t change.')
                    ->info()
                    ->visible(fn (OpeningBalance $record): bool => SemesterResult::query()->where('student_id', $record->student_id)->exists()),
                Callout::make('The school\'s CGPA differs from CTGP ÷ CTCR')
                    ->description('The student\'s results can\'t be compiled until someone reviews this: check the figures with the school, correct them if needed, then use "Review CGPA difference".')
                    ->danger()
                    ->visible(fn (OpeningBalance $record): bool => $record->needsMismatchReview()),
                Section::make('Student')
                    ->icon(Heroicon::OutlinedUser)
                    ->columns(['default' => 2, 'md' => 4])
                    ->schema([
                        TextEntry::make('student.name')->label('Name')->weight('semibold'),
                        TextEntry::make('student.matric_number')->label('Matric number'),
                        TextEntry::make('student.department.name')->label('Department'),
                        TextEntry::make('student.level')->label('Level'),
                    ]),
                Section::make('Brought in from before Lumix')
                    ->icon(Heroicon::OutlinedCalculator)
                    ->columns(['default' => 2, 'md' => 3, 'xl' => 6])
                    ->schema([
                        TextEntry::make('ctcr')->label('CTCR (units registered)'),
                        TextEntry::make('ctce')->label('CTCE (units earned)'),
                        TextEntry::make('ctgp')->label('CTGP (grade points)')->formatStateUsing($point),
                        TextEntry::make('computed_cgpa')->label('CGPA (CTGP ÷ CTCR)')->formatStateUsing($point)->weight('bold'),
                        TextEntry::make('issued_cgpa')->label('School\'s CGPA')->formatStateUsing($point)->placeholder('Not given'),
                        TextEntry::make('cgpa_check')
                            ->label('Check')
                            ->badge()
                            ->state(fn (OpeningBalance $record): string => match (true) {
                                $record->cgpa_matches === null => 'No CGPA given',
                                $record->cgpa_matches => 'Matches',
                                $record->mismatch_reviewed_at !== null => 'Differs, reviewed',
                                default => 'Differs: review',
                            })
                            ->color(fn (string $state): string => match ($state) {
                                'Matches' => 'success',
                                'Differs: review' => 'danger',
                                'Differs, reviewed' => 'warning',
                                default => 'gray',
                            }),
                        TextEntry::make('mismatch_note')
                            ->label('Review')
                            ->columnSpanFull()
                            ->visible(fn (OpeningBalance $record): bool => $record->mismatch_reviewed_at !== null)
                            ->state(fn (OpeningBalance $record): string => "{$record->mismatch_note} — ".(User::find($record->mismatch_reviewed_by)?->name ?? 'a former user').', '.$record->mismatch_reviewed_at?->format('j M Y')),
                    ]),
                Section::make('Outstanding courses')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->description('Failed before Lumix and not passed since; already inside CTCR and CTGP. A course linked to a Lumix course counts as repeated when the student passes that course. One not linked still counts as outstanding.')
                    ->schema([
                        RepeatableEntry::make('failedCourses')
                            ->hiddenLabel()
                            ->placeholder('None')
                            ->table([
                                TableColumn::make('Code (as given)'),
                                TableColumn::make('Units'),
                                TableColumn::make('Grade point'),
                                TableColumn::make('Status'),
                                TableColumn::make('Linked to'),
                                TableColumn::make('Candidates'),
                            ])
                            ->schema([
                                TextEntry::make('course_code')->weight('semibold'),
                                TextEntry::make('credit_units'),
                                TextEntry::make('grade_point')->formatStateUsing($point),
                                TextEntry::make('match_status')
                                    ->badge()
                                    ->formatStateUsing(fn (string $state): string => OpeningBalanceFailedCourse::STATUSES[$state] ?? $state)
                                    ->color(fn (string $state): string => in_array($state, [OpeningBalanceFailedCourse::MATCHED, OpeningBalanceFailedCourse::LINKED], true) ? 'success' : 'warning'),
                                TextEntry::make('course.code')
                                    ->placeholder('Not linked')
                                    ->formatStateUsing(fn (string $state, OpeningBalanceFailedCourse $record): string => $state.' — '.($record->course?->department?->name ?? 'shared')),
                                TextEntry::make('candidates')
                                    ->placeholder('—')
                                    ->state(fn (OpeningBalanceFailedCourse $record): array => self::courseLabels($record->candidates ?? []))
                                    ->badge()
                                    ->color('gray'),
                            ]),
                    ]),
                Section::make('History')
                    ->icon(Heroicon::OutlinedClock)
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('changes')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('When'),
                                TableColumn::make('Change'),
                                TableColumn::make('Before'),
                                TableColumn::make('After'),
                                TableColumn::make('Reason'),
                                TableColumn::make('By'),
                            ])
                            ->schema([
                                TextEntry::make('changed_at')->dateTime('j M Y, H:i'),
                                TextEntry::make('action')
                                    ->badge()
                                    ->formatStateUsing(fn (string $state): string => OpeningBalanceChange::ACTIONS[$state] ?? $state)
                                    ->color(fn (string $state): string => match ($state) {
                                        'imported' => 'success',
                                        'reviewed', 'linked' => 'info',
                                        default => 'warning',
                                    }),
                                TextEntry::make('old_values')->state(fn (OpeningBalanceChange $record): ?string => self::describe($record->old_values))->placeholder('—'),
                                TextEntry::make('new_values')->state(fn (OpeningBalanceChange $record): ?string => self::describe($record->new_values))->placeholder('—'),
                                TextEntry::make('reason')->placeholder('—'),
                                TextEntry::make('changed_by'),
                            ]),
                    ]),
            ]);
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, string>
     */
    public static function courseLabels(array $ids): array
    {
        return Course::query()->whereKey($ids)->with('department')->orderBy('code')->get()
            ->map(fn (Course $course): string => "{$course->code} — ".($course->department?->name ?? 'shared'))
            ->all();
    }

    /**
     * "CTCR 30 · CTCE 27 · CTGP 90.00 · CGPA 3.00 · Outstanding: GST101 (2 units, 0.00)"
     *
     * @param  array<string, mixed>|null  $values
     */
    public static function describe(?array $values): ?string
    {
        if ($values === null) {
            return null;
        }

        return "CTCR {$values['ctcr']} · CTCE {$values['ctce']} · CTGP {$values['ctgp']} · CGPA ".($values['computed_cgpa'] ?? '—')
            .($values['outstanding'] === [] ? '' : ' · Outstanding: '.implode('; ', $values['outstanding']));
    }
}
