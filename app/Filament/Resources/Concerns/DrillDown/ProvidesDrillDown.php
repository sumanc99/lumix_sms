<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use Filament\Actions\Action;

/**
 * What a resource must offer for the shared drill-down pages. Resources
 * define getDrillDownSource(), getDrillDownUnit() and
 * getDrillDownEmptyMessage(), and register the pages under the keys
 * index, departments, levels and list.
 */
trait ProvidesDrillDown
{
    /**
     * URL of the last step for one department and level (null level = records without one).
     */
    public static function getListUrl(int $departmentId, ?string $levelCode): string
    {
        return static::getUrl('list', [
            'department' => $departmentId,
            'level' => $levelCode ?: DrillDownSource::NO_LEVEL,
        ]);
    }

    /**
     * Text shown on a card when some of its records need attention.
     */
    public static function getDrillDownBadge(int $attention): ?string
    {
        return null;
    }

    /**
     * Cards added after the normal ones on a step, for records that do not
     * fit the Faculty > Department > Level tree (e.g. shared electives).
     *
     * @param  'faculty'|'department'|'level'  $step
     * @return array<int, array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null}>
     */
    public static function getDrillDownExtraCards(string $step, ?int $facultyId = null, ?int $departmentId = null): array
    {
        return [];
    }

    /**
     * @return array<int, Action>
     */
    public static function getDrillDownHeaderActions(): array
    {
        return [];
    }
}
