<?php

namespace App\Filament\Resources\OpeningBalances\Pages;

use App\Actions\Results\ManageOpeningBalance;
use App\Filament\Resources\OpeningBalances\OpeningBalanceResource;
use App\Models\Course;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceFailedCourse;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;

/**
 * One student's opening balance, and every change to it. Each change goes
 * through ManageOpeningBalance, which checks it and records it.
 */
class ViewOpeningBalance extends ViewRecord
{
    protected static string $resource = OpeningBalanceResource::class;

    public function getTitle(): string
    {
        return 'Opening balance: '.$this->balance()->student->name;
    }

    protected function getHeaderActions(): array
    {
        $canManage = fn (): bool => auth()->user()->can('update', $this->balance());
        $canEdit = fn (): bool => $canManage() && ! $this->balance()->isLocked();
        $reason = fn (bool $required = true): Textarea => Textarea::make('reason')->label($required ? 'Reason' : 'Reason (optional)')->required($required)->rows(2);
        $courseOptions = fn (bool $linked): array => $this->balance()->failedCourses()->get()
            ->filter(fn (OpeningBalanceFailedCourse $course): bool => $course->isLinked() === $linked)
            ->mapWithKeys(fn (OpeningBalanceFailedCourse $course): array => [$course->id => "{$course->course_code} ({$course->credit_units} units)"])
            ->all();

        return [
            Action::make('reviewMismatch')
                ->label('Review CGPA difference')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('danger')
                ->visible(fn (): bool => $canManage() && $this->balance()->needsMismatchReview())
                ->modalDescription(fn (): string => 'The school gave '.number_format((float) $this->balance()->issued_cgpa, 2).'; CTGP ÷ CTCR is '.number_format((float) $this->balance()->computed_cgpa, 2).'. Lumix uses its own figure. Say what you found.')
                ->schema([Textarea::make('note')->label('What you found')->required()->rows(3)])
                ->action(fn (array $data) => $this->change(fn (ManageOpeningBalance $manage) => $manage->reviewMismatch($this->balance(), $data['note'], auth()->user()), 'Review recorded')),
            Action::make('linkCourse')
                ->label('Link course')
                ->icon(Heroicon::OutlinedLink)
                ->visible(fn (): bool => $canManage() && $courseOptions(false) !== [])
                ->modalDescription('Say which Lumix course an outstanding course is, so that passing it counts as the repeat.')
                ->schema(fn (): array => [
                    Select::make('failed_course_id')
                        ->label('Outstanding course')
                        ->options($courseOptions(false))
                        ->required()
                        ->live(),
                    Select::make('course_id')
                        ->label('Lumix course')
                        ->searchable()
                        ->options(fn ($get): array => $this->linkOptions($get('failed_course_id')))
                        ->required(),
                    $reason(false),
                ])
                ->action(fn (array $data) => $this->change(fn (ManageOpeningBalance $manage) => $manage->link($this->failed($data['failed_course_id']), (int) $data['course_id'], auth()->user(), $data['reason'] ?? null), 'Course linked')),
            ActionGroup::make([
                Action::make('edit')
                    ->label('Edit figures')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible($canEdit)
                    ->fillForm(fn (): array => [
                        'ctcr' => $this->balance()->ctcr,
                        'ctce' => $this->balance()->ctce,
                        'ctgp' => number_format((float) $this->balance()->ctgp, 2, '.', ''),
                        'issued_cgpa' => $this->balance()->issued_cgpa === null ? null : number_format((float) $this->balance()->issued_cgpa, 2, '.', ''),
                    ])
                    ->schema([
                        Grid::make(['default' => 2])->schema([
                            TextInput::make('ctcr')->label('CTCR')->numeric()->integer()->required(),
                            TextInput::make('ctce')->label('CTCE')->numeric()->integer()->required(),
                            TextInput::make('ctgp')->label('CTGP')->numeric()->required(),
                            TextInput::make('issued_cgpa')->label('School\'s CGPA')->numeric()->helperText('Leave blank if not given.'),
                        ]),
                        $reason(),
                    ])
                    ->action(fn (array $data) => $this->change(fn (ManageOpeningBalance $manage) => $manage->edit($this->balance(), $data, $data['reason'], auth()->user()), 'Figures saved')),
                Action::make('addCourse')
                    ->label('Add outstanding course')
                    ->icon(Heroicon::OutlinedPlus)
                    ->visible($canEdit)
                    ->schema([
                        Grid::make(['default' => 3])->schema([
                            TextInput::make('code')->label('Course code')->required(),
                            TextInput::make('units')->label('Credit units')->numeric()->integer()->required(),
                            TextInput::make('grade_point')->label('Grade point')->numeric()->default(0)->required(),
                        ]),
                        $reason(),
                    ])
                    ->action(fn (array $data) => $this->change(fn (ManageOpeningBalance $manage) => $manage->addCourse($this->balance(), $data['code'], $data['units'], $data['grade_point'], $data['reason'], auth()->user()), 'Course added')),
                Action::make('unlinkCourse')
                    ->label('Unlink course')
                    ->icon(Heroicon::OutlinedLinkSlash)
                    ->visible(fn (): bool => $canManage() && $courseOptions(true) !== [])
                    ->schema(fn (): array => [Select::make('failed_course_id')->label('Outstanding course')->options($courseOptions(true))->required(), $reason()])
                    ->action(fn (array $data) => $this->change(fn (ManageOpeningBalance $manage) => $manage->unlink($this->failed($data['failed_course_id']), $data['reason'], auth()->user()), 'Course unlinked')),
                Action::make('removeCourse')
                    ->label('Remove outstanding course')
                    ->icon(Heroicon::OutlinedMinus)
                    ->visible(fn (): bool => $canEdit() && $this->balance()->failedCourses()->exists())
                    ->schema(fn (): array => [Select::make('failed_course_id')->label('Outstanding course')->options($courseOptions(true) + $courseOptions(false))->required(), $reason()])
                    ->action(fn (array $data) => $this->change(fn (ManageOpeningBalance $manage) => $manage->removeCourse($this->failed($data['failed_course_id']), $data['reason'], auth()->user()), 'Course removed')),
                Action::make('deleteBalance')
                    ->label('Delete opening balance')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible($canEdit)
                    ->requiresConfirmation()
                    ->modalDescription('The student will have no opening balance: their results will start from nothing. The history is kept.')
                    ->schema([$reason()])
                    ->action(function (array $data): void {
                        if ($this->change(fn (ManageOpeningBalance $manage) => $manage->delete($this->balance(), $data['reason'], auth()->user()), 'Opening balance deleted', refresh: false)) {
                            $this->redirect(OpeningBalanceResource::getUrl('index'));
                        }
                    }),
            ])
                ->label('More')
                ->icon(Heroicon::OutlinedEllipsisVertical)
                ->button()
                ->color('gray')
                ->visible($canManage),
        ];
    }

    /**
     * The courses an outstanding course could be linked to: the candidates
     * found at import first, then every course of the student's programme.
     *
     * @return array<string, array<int, string>>
     */
    protected function linkOptions(mixed $failedCourseId): array
    {
        $failed = $this->balance()->failedCourses()->find($failedCourseId);
        $label = fn (Course $course): string => "{$course->code} — {$course->title} (".($course->department?->name ?? 'shared').')';
        $all = Course::query()
            ->where('school_id', $this->balance()->school_id)
            ->where('programme_type', $this->balance()->student->department?->programme_type)
            ->with('department')
            ->orderBy('code')
            ->get();

        $candidates = $all->whereIn('id', $failed?->candidates ?? []);

        return array_filter([
            'Suggested' => $candidates->mapWithKeys(fn (Course $course): array => [$course->id => $label($course)])->all(),
            'All courses of the programme' => $all->whereNotIn('id', $candidates->pluck('id'))->mapWithKeys(fn (Course $course): array => [$course->id => $label($course)])->all(),
        ]);
    }

    protected function balance(): OpeningBalance
    {
        /** @var OpeningBalance */
        return $this->getRecord();
    }

    protected function failed(mixed $id): OpeningBalanceFailedCourse
    {
        return $this->balance()->failedCourses()->findOrFail($id);
    }

    /**
     * @param  callable(ManageOpeningBalance): mixed  $change
     */
    protected function change(callable $change, string $done, bool $refresh = true): bool
    {
        try {
            $change(app(ManageOpeningBalance::class));
        } catch (DomainException $exception) {
            Notification::make()->danger()->title('Not changed')->body($exception->getMessage())->persistent()->send();

            return false;
        }

        if ($refresh) {
            $this->getRecord()->refresh();
        }

        Notification::make()->success()->title($done)->send();

        return true;
    }
}
