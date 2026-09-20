<?php

namespace App\Filament\Staff\Resources\Courses\Tables;

use App\Filament\Staff\Resources\Courses\CourseSheetActions;
use App\Models\Course;
use App\Models\User;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('credit_units')
                    ->label('Units')
                    ->sortable(),
                TextColumn::make('lecturers.name')
                    ->label('Lecturers')
                    ->badge(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('assignLecturers')
                    ->label('Assign lecturers')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->authorize('assignLecturers')
                    ->fillForm(fn (Course $record): array => ['lecturers' => $record->lecturers()->pluck('users.id')->all()])
                    ->schema([
                        Select::make('lecturers')
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->options(fn (): array => User::query()
                                ->where('school_id', auth()->user()->school_id)
                                ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'Lecturer'))
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->helperText('A course can have more than one lecturer. This sets them for the current session.'),
                    ])
                    ->action(function (Course $record, array $data): void {
                        try {
                            $record->assignLecturers($data['lecturers'] ?? []);
                        } catch (DomainException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title('Lecturers updated for the current session')->send();
                    }),
                CourseSheetActions::group(),
                ViewAction::make(),
            ]);
    }
}
