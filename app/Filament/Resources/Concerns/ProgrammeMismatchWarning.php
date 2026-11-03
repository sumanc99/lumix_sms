<?php

namespace App\Filament\Resources\Concerns;

use App\Models\Course;
use App\Models\Student;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/**
 * The "Programme mismatch" badge and filter shared by the Students and
 * Courses lists of both panels: a level typed for one programme used with a
 * department or course of the other. A warning only; nothing is blocked.
 * The list's query must add the level's programme type (withProgrammeTypes()
 * or withLevelProgrammeType()) so the badge needs no query per row.
 */
class ProgrammeMismatchWarning
{
    public static function column(string $explanation): TextColumn
    {
        return TextColumn::make('programme_mismatch')
            ->label('Warnings')
            ->state(fn (Student|Course $record): ?string => $record->hasProgrammeMismatch() ? 'Programme mismatch' : null)
            ->badge()
            ->color('warning')
            ->tooltip(fn (Student|Course $record): ?string => $record->hasProgrammeMismatch() ? $explanation : null);
    }

    public static function filter(): Filter
    {
        return Filter::make('programme_mismatch')
            ->label('Programme mismatch')
            ->toggle()
            ->query(fn (Builder $query): Builder => $query->withProgrammeMismatch());
    }
}
