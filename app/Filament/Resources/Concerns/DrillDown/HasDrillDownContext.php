<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use App\Models\Department;
use App\Models\Faculty;

/**
 * Breadcrumbs and the "where am I" line shared by every drill-down page, so
 * Courses and Course Approvals look and behave the same.
 */
trait HasDrillDownContext
{
    protected static function drillDownSource(): DrillDownSource
    {
        return static::getResource()::getDrillDownSource();
    }

    /**
     * The deepest item passed in is the current page, so it is the last
     * crumb and not a link. An HOD (fixed department) has no Faculty or
     * Department picker to go back to, so those crumbs are left out. Pass a
     * level URL and a current label when the page sits below the level (a record).
     *
     * @return array<int|string, string>
     */
    protected function contextBreadcrumbs(?Faculty $faculty = null, ?Department $department = null, ?string $levelName = null, ?string $levelUrl = null, ?string $current = null): array
    {
        $resource = static::getResource();
        $fixed = static::drillDownSource()->fixedDepartmentId() !== null;

        /** @var array<int, array{0: string, 1: string|null}> $trail */
        $trail = [];

        if (! $fixed) {
            $trail[] = [$resource::getNavigationLabel(), $resource::getUrl('index')];

            if ($faculty) {
                $trail[] = [$faculty->name, $resource::getUrl('departments', ['faculty' => $faculty->getKey()])];
            }
        }

        if ($department) {
            $trail[] = [$department->name, $resource::getUrl('levels', ['department' => $department->getKey()])];
        }

        if ($levelName !== null) {
            $trail[] = [$levelName, $levelUrl];
        }

        if ($current !== null) {
            $trail[] = [$current, null];
        }

        $last = array_key_last($trail);
        $crumbs = [];

        foreach ($trail as $index => [$label, $url]) {
            if ($index === $last || $url === null) {
                $crumbs[] = $label;
            } else {
                $crumbs[$url] = $label;
            }
        }

        return $crumbs;
    }

    protected function contextLine(?Faculty $faculty = null, ?Department $department = null, ?string $levelName = null): ?string
    {
        $parts = array_filter([
            $faculty ? "Faculty: {$faculty->name}" : null,
            $department ? "Department: {$department->name}" : null,
            $levelName !== null ? "Level: {$levelName}" : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }
}
