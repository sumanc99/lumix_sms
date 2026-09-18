<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use App\Models\Course;
use App\Models\Department;

/**
 * For a Courses resource: shows the faculty-level and school-wide shared
 * electives next to the Faculty > Department > Level tree, since they belong
 * to no single department. Counts come from the resource's own scoped query,
 * so a user only ever sees the electives they may see.
 *
 * The resource must register the pages `faculty-electives`
 * (/electives/faculty/{faculty}) and `school-electives` (/electives/school).
 */
trait HasSharedElectives
{
    use ProvidesDrillDown;

    public static function getDrillDownExtraCards(string $step, ?int $facultyId = null, ?int $departmentId = null): array
    {
        // A user tied to one department (an HOD) starts at the level step; everyone else browses from the top.
        $singleDepartment = static::getDrillDownSource()->fixedDepartmentId() !== null;

        return match (true) {
            $step === 'faculty' && ! $singleDepartment => array_filter([static::schoolElectivesCard()]),
            $step === 'department' && ! $singleDepartment => array_filter([static::facultyElectivesCard($facultyId)]),
            $step === 'level' && $singleDepartment => array_filter([
                static::facultyElectivesCard(Department::query()->whereKey($departmentId)->value('faculty_id')),
                static::schoolElectivesCard(),
            ]),
            default => [],
        };
    }

    /**
     * Where a saved course belongs in the drill-down.
     */
    public static function getCourseListUrl(Course $course): string
    {
        return match ($course->scope) {
            Course::SCOPE_DEPARTMENT => static::getListUrl($course->department_id, $course->level_code),
            Course::SCOPE_FACULTY => static::getUrl('faculty-electives', ['faculty' => $course->faculty_id]),
            default => static::getUrl('school-electives'),
        };
    }

    /**
     * @return array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null}|null
     */
    protected static function facultyElectivesCard(?int $facultyId): ?array
    {
        $count = $facultyId === null ? 0 : static::getEloquentQuery()->facultyElectives()->where('faculty_id', $facultyId)->count();

        return $count === 0 ? null : [
            'title' => 'Faculty electives',
            'subtitle' => 'Shared by departments of this faculty',
            'count' => $count,
            'unit' => static::getDrillDownUnit(),
            'url' => static::getUrl('faculty-electives', ['faculty' => $facultyId]),
            'badge' => null,
        ];
    }

    /**
     * @return array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null}|null
     */
    protected static function schoolElectivesCard(): ?array
    {
        $count = static::getEloquentQuery()->schoolElectives()->count();

        return $count === 0 ? null : [
            'title' => 'School-wide electives',
            'subtitle' => 'Open across the whole school',
            'count' => $count,
            'unit' => static::getDrillDownUnit(),
            'url' => static::getUrl('school-electives'),
            'badge' => null,
        ];
    }
}
