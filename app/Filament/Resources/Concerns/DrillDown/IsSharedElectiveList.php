<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Shared behaviour of the Faculty electives and School-wide electives list
 * pages of a Courses resource. Both narrow the resource's already-scoped
 * query, so nothing outside the user's own school (or, for an HOD, the
 * electives open to their department) can appear.
 */
trait IsSharedElectiveList
{
    use HasDrillDownContext;

    public function table(Table $table): Table
    {
        return $table->pushColumns([
            TextColumn::make('level_code')
                ->label('Level')
                ->formatStateUsing(fn (?string $state): ?string => Level::optionsForSchool(auth()->user()->school_id)[$state] ?? $state),
            TextColumn::make('eligibleDepartments.name')
                ->label('Departments')
                ->badge()
                ->placeholder('All departments'),
        ]);
    }

    /**
     * A faculty of the user's school; an HOD may only open their own faculty.
     */
    protected function resolveElectiveFaculty(int|string $id): Faculty
    {
        $faculty = Faculty::query()->where('school_id', auth()->user()->school_id)->findOrFail($id);

        $fixedDepartmentId = static::drillDownSource()->fixedDepartmentId();

        abort_unless(
            $fixedDepartmentId === null
                || Department::query()->whereKey($fixedDepartmentId)->value('faculty_id') === $faculty->getKey(),
            404,
        );

        return $faculty;
    }

    /**
     * @return array<int|string, string>
     */
    protected function electiveBreadcrumbs(?Faculty $faculty, string $current): array
    {
        $resource = static::getResource();
        $fixedDepartmentId = static::drillDownSource()->fixedDepartmentId();

        if ($fixedDepartmentId !== null) {
            $department = Department::query()->findOrFail($fixedDepartmentId);

            return [$resource::getUrl('levels', ['department' => $department->getKey()]) => $department->name, $current];
        }

        return [
            $resource::getUrl('index') => $resource::getNavigationLabel(),
            ...($faculty ? [$resource::getUrl('departments', ['faculty' => $faculty->getKey()]) => $faculty->name] : []),
            $current,
        ];
    }
}
