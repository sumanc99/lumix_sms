<?php

namespace App\Filament\Resources\Courses\Tables;

use App\Filament\Resources\Concerns\ProgrammeMismatchWarning;
use App\Filament\Staff\Resources\Courses\CourseSheetActions;
use App\Models\Course;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withLevelProgrammeType())
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable(),
                TextColumn::make('semester')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst((string) $state)),
                TextColumn::make('programme_type')
                    ->label('Programme')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Course::PROGRAMME_TYPES[$state] ?? 'Not set')
                    ->color(fn (?string $state): string => match ($state) {
                        'degree' => 'info',
                        'diploma' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('credit_units')
                    ->label('Units'),
                IconColumn::make('is_elective')
                    ->label('Elective')
                    ->boolean(),
                ProgrammeMismatchWarning::column("This course's level is set up for the other programme (Degree or Diploma) than the course."),
            ])
            ->filters([
                SelectFilter::make('semester')
                    ->options(['first' => 'First semester', 'second' => 'Second semester']),
                SelectFilter::make('programme_type')
                    ->label('Programme')
                    ->options(Course::PROGRAMME_TYPES),
                ProgrammeMismatchWarning::filter(),
            ])
            ->recordActions([
                // the same attendance, CA and marks upload actions the Exam Officer has
                CourseSheetActions::group(),
                EditAction::make(),
                // the policy refuses a course with registrations; show why instead of hiding it
                DeleteAction::make()
                    ->authorizationTooltip(),
            ]);
    }
}
