<?php

namespace App\Filament\Staff\Resources\CourseRegistrationSubmissions\Tables;

use App\Models\CourseRegistrationSubmission;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * The students of one department and level with their course lists. Shared
 * by the Admin and Staff panels; $resource is the resource whose review page
 * a row opens.
 */
class CourseRegistrationSubmissionsTable
{
    /**
     * @param  class-string  $resource
     */
    public static function configure(Table $table, string $resource): Table
    {
        return $table
            ->defaultSort('submitted_at', 'desc')
            ->recordUrl(fn (CourseRegistrationSubmission $record): string => $resource::getUrl('review', ['record' => $record]))
            ->columns([
                TextColumn::make('student.name')
                    ->label('Student')
                    ->searchable(),
                TextColumn::make('student.matric_number')
                    ->label('Matric number')
                    ->searchable(),
                TextColumn::make('academicSession.name')
                    ->label('Session'),
                TextColumn::make('registrations_count')
                    ->label('Courses'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        CourseRegistrationSubmission::APPROVED => 'success',
                        CourseRegistrationSubmission::REJECTED => 'danger',
                        default => 'warning',
                    })
                    ->formatStateUsing(fn (string $state): string => $state === CourseRegistrationSubmission::SUBMITTED ? 'Awaiting approval' : ucfirst($state)),
                TextColumn::make('submitted_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        CourseRegistrationSubmission::SUBMITTED => 'Awaiting approval',
                        CourseRegistrationSubmission::APPROVED => 'Approved',
                        CourseRegistrationSubmission::REJECTED => 'Rejected',
                    ]),
            ])
            ->recordActions([
                Action::make('review')
                    ->label('Review')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (CourseRegistrationSubmission $record): string => $resource::getUrl('review', ['record' => $record])),
            ]);
    }
}
