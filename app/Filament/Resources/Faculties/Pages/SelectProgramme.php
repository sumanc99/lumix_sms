<?php

namespace App\Filament\Resources\Faculties\Pages;

use App\Filament\Resources\Faculties\FacultyResource;
use App\Models\Faculty;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Step 1 of Programme -> Faculties: the two programme sections.
 */
class SelectProgramme extends Page
{
    protected static string $resource = FacultyResource::class;

    protected string $view = 'filament.drilldown.cards';

    protected static ?string $title = 'Faculties';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', Faculty::class) ?? false;
    }

    /**
     * @return Collection<int, array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null}>
     */
    public function getCards(): Collection
    {
        $schoolId = auth()->user()->school_id;

        $counts = Faculty::query()
            ->where('school_id', $schoolId)
            ->selectRaw('programme_type, count(*) as total')
            ->groupBy('programme_type')
            ->pluck('total', 'programme_type');

        return collect(Faculty::PROGRAMME_TYPES)
            ->map(fn (string $label, string $programmeType): array => [
                'title' => $label,
                'subtitle' => null,
                'count' => (int) ($counts[$programmeType] ?? 0),
                'unit' => 'Faculty',
                'url' => FacultyResource::getListUrl($programmeType),
                'badge' => null,
            ])
            ->values();
    }

    public function getEmptyMessage(): string
    {
        return 'No faculties have been added to your school yet.';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkCreate')
                ->label('Add in bulk')
                ->url(fn (): string => FacultyResource::getUrl('bulk-create')),
            Action::make('create')
                ->label('New faculty')
                ->url(fn (): string => FacultyResource::getUrl('create')),
        ];
    }
}
