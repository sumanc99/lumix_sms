<?php

namespace App\Filament\Staff\Pages;

use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\CbtTest;
use App\Models\Level;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * The Exam Officer's CBT desk: what is live right now (open one to close it)
 * and what lecturers have submitted for approval (open one to review, approve
 * or return it). Built from the same scoped CBT query as the CBT screens, so
 * it only ever shows the officer's own school and never a lecturer's drafts.
 */
class CbtManagement extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $navigationLabel = 'CBT Management';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'CBT Management';

    protected string $view = 'filament.staff.pages.cbt-management';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->isExamOfficer() || $user?->isAdmin();
    }

    /**
     * @return Collection<int, CbtTest>
     */
    public function getLiveCbts(): Collection
    {
        return $this->cbtsWithStatus(CbtTest::LIVE);
    }

    /**
     * @return Collection<int, CbtTest>
     */
    public function getPendingCbts(): Collection
    {
        return $this->cbtsWithStatus(CbtTest::PENDING_REVIEW);
    }

    public function levelName(?string $code): string
    {
        return $code ? (Level::optionsForSchool(auth()->user()->school_id)[$code] ?? $code) : 'No level set';
    }

    public function urlFor(CbtTest $cbt): string
    {
        return CbtTestResource::getUrl('view', ['record' => $cbt]);
    }

    /**
     * @return Collection<int, CbtTest>
     */
    protected function cbtsWithStatus(string $status): Collection
    {
        return CbtTestResource::getEloquentQuery()
            ->where('cbt_tests.status', $status)
            ->with(['course.department', 'createdBy'])
            ->withCount('questions')
            ->orderByDesc('updated_at')
            ->get();
    }
}
