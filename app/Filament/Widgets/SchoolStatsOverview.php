<?php

namespace App\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class SchoolStatsOverview extends StatsOverviewWidget
{
    /**
     * Every count is taken through the signed-in Admin's own school relations,
     * so rows from other schools can never be included.
     *
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $school = auth()->user()?->school;

        return [
            Stat::make('Total Faculties', $school?->faculties()->count() ?? 0)
                ->icon(Heroicon::OutlinedAcademicCap),
            Stat::make('Total Departments', $school?->departments()->count() ?? 0)
                ->icon(Heroicon::OutlinedBuildingOffice2),
            Stat::make('Total Students', $school?->departmentStudents()->count() ?? 0)
                ->icon(Heroicon::OutlinedUser),
            Stat::make('Total Staff', $school?->users()
                ->whereDoesntHave('roles', fn (Builder $query) => $query->where('name', 'Super Admin'))
                ->count() ?? 0)
                ->icon(Heroicon::OutlinedUserGroup),
        ];
    }
}
