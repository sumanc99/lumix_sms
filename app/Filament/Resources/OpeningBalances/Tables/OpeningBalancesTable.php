<?php

namespace App\Filament\Resources\OpeningBalances\Tables;

use App\Models\Department;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceFailedCourse;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OpeningBalancesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['student.department'])
                ->withCount([
                    'failedCourses',
                    'failedCourses as unlinked_count' => fn (Builder $query) => $query->whereNotIn('match_status', [OpeningBalanceFailedCourse::MATCHED, OpeningBalanceFailedCourse::LINKED]),
                ]))
            ->defaultSort('updated_at', 'desc')
            ->emptyStateHeading('No opening balances yet')
            ->emptyStateDescription('Continuing students\' results from before Lumix come in as totals (CTCR, CTCE, CTGP) and the failed courses they still owe. Download the template, fill it in and import it.')
            ->columns([
                TextColumn::make('student.name')
                    ->label('Student')
                    ->description(fn (OpeningBalance $record): string => $record->student->matric_number)
                    ->searchable(['name', 'matric_number'])
                    ->sortable(),
                TextColumn::make('student.department.name')
                    ->label('Department')
                    ->description(fn (OpeningBalance $record): ?string => $record->student->level),
                TextColumn::make('ctcr')->label('CTCR')->numeric()->alignEnd(),
                TextColumn::make('ctce')->label('CTCE')->numeric()->alignEnd(),
                TextColumn::make('ctgp')->label('CTGP')->numeric(decimalPlaces: 2)->alignEnd(),
                TextColumn::make('computed_cgpa')
                    ->label('CGPA')
                    ->numeric(decimalPlaces: 2)
                    ->description(fn (OpeningBalance $record): ?string => $record->issued_cgpa !== null && $record->cgpa_matches === false ? 'School: '.number_format((float) $record->issued_cgpa, 2) : null)
                    ->alignEnd(),
                TextColumn::make('cgpa_check')
                    ->label('CGPA check')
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
                TextColumn::make('failed_courses_count')
                    ->label('Outstanding')
                    ->badge()
                    ->color('gray')
                    ->description(fn (OpeningBalance $record): ?string => $record->unlinked_count > 0 ? "{$record->unlinked_count} not linked" : null),
                TextColumn::make('locked_at')
                    ->label('Locked')
                    ->dateTime('j M Y')
                    ->placeholder('Not yet')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('department')
                    ->label('Department')
                    ->options(fn (): array => Department::query()->where('school_id', auth()->user()->school_id)->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) ? $query : $query->whereHas('student', fn (Builder $student) => $student->where('department_id', $data['value']))),
                Filter::make('needs_review')
                    ->label('CGPA difference to review')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->where('cgpa_matches', false)->whereNull('mismatch_reviewed_at')),
                Filter::make('unlinked')
                    ->label('Has courses not linked')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereHas('failedCourses', fn (Builder $course) => $course->whereNotIn('match_status', [OpeningBalanceFailedCourse::MATCHED, OpeningBalanceFailedCourse::LINKED]))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
