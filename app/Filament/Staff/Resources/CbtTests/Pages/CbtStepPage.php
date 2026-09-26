<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Filament\Staff\Resources\CbtTests\CbtDrillDown;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;

/**
 * A card-picker step of Department -> Level -> Course -> CBT, using the same
 * card layout as the Courses and Course Registrations drill-downs.
 */
abstract class CbtStepPage extends Page
{
    protected static string $resource = CbtTestResource::class;

    protected string $view = 'filament.drilldown.cards';

    public static function canAccess(array $parameters = []): bool
    {
        return CbtTestResource::canViewAny();
    }

    /**
     * @return Collection<int, array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null}>
     */
    abstract public function getCards(): Collection;

    public function getEmptyMessage(): string
    {
        if (auth()->user()->isAdmin()) {
            return 'There are no courses to show yet. Create a course first, then write a CBT for it.';
        }

        return auth()->user()->isLecturer()
            ? 'There are no courses to show yet. You need to be assigned to a course this semester to write a CBT for it.'
            : 'No CBTs have been submitted for review yet.';
    }

    protected function drillDown(): CbtDrillDown
    {
        return CbtTestResource::getDrillDown();
    }

    protected function pendingBadge(int $pending): ?string
    {
        return $pending > 0 ? "{$pending} waiting for review" : null;
    }

    /**
     * @param  array<int, array{0: string, 1: string|null}>  $steps  crumbs from the root; the last is the current page
     * @return array<int|string, string>
     */
    protected function crumbs(array $steps): array
    {
        $crumbs = [CbtTestResource::getUrl('index') => 'CBT Tests'];
        $last = array_key_last($steps);

        foreach ($steps as $index => [$label, $url]) {
            if ($index === $last || $url === null) {
                $crumbs[] = $label;
            } else {
                $crumbs[$url] = $label;
            }
        }

        return $crumbs;
    }
}
