<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use Illuminate\Database\Eloquent\Builder;

class CourseDrillDownSource extends DrillDownSource
{
    protected function facultyKey(): string
    {
        return '(select departments.faculty_id from departments where departments.id = courses.department_id)';
    }

    protected function departmentKey(): string
    {
        return 'courses.department_id';
    }

    protected function levelKey(): string
    {
        return 'courses.level_code';
    }

    public function narrow(Builder $query, int $departmentId, string $levelCode): Builder
    {
        return $query
            ->where('courses.department_id', $departmentId)
            ->when(
                $levelCode === self::NO_LEVEL,
                fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('courses.level_code')->orWhere('courses.level_code', '')),
                fn (Builder $query) => $query->where('courses.level_code', $levelCode),
            );
    }
}
