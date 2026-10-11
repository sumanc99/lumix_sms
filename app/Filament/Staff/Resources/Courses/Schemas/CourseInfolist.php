<?php

namespace App\Filament\Staff\Resources\Courses\Schemas;

use App\Models\Course;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class CourseInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('code'),
                TextEntry::make('title'),
                TextEntry::make('department.name')
                    ->label('Department')
                    ->formatStateUsing(fn (Course $record): ?string => $record->department?->labelWithProgramme()),
                TextEntry::make('credit_units')
                    ->label('Credit units'),
                TextEntry::make('is_cbt')
                    ->label('CBT enabled')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No'),
            ]);
    }
}
