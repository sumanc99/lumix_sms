<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * A card-picker step of the drill-down (Faculty, Department or Level).
 */
abstract class DrillDownStepPage extends Page
{
    use HasDrillDownContext;

    protected string $view = 'filament.drilldown.cards';

    public static function canAccess(array $parameters = []): bool
    {
        return static::getResource()::canViewAny();
    }

    /**
     * @return Collection<int, array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null}>
     */
    abstract public function getCards(): Collection;

    abstract public function getEmptyMessage(): string;

    public function getSubheading(): string|Htmlable|null
    {
        return $this->getContextLine();
    }

    abstract protected function getContextLine(): ?string;

    protected function getHeaderActions(): array
    {
        return static::getResource()::getDrillDownHeaderActions();
    }
}
