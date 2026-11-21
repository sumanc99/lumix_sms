<?php

namespace App\Filament\Resources\ScoreAdjustments\Pages;

use App\Actions\Results\ManageScoreAdjustments;
use App\Filament\Resources\ScoreAdjustments\ScoreAdjustmentResource;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\Course;
use App\Models\ScoreAdjustmentBatch;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * The queue waiting for a decision, the self-approved fail→pass changes, and
 * every adjustment; asking for a correction or a moderation, and for the
 * Admin, a moderation asked for and approved in one step.
 */
class ListScoreAdjustments extends ListRecords
{
    protected static string $resource = ScoreAdjustmentResource::class;

    public function getTabs(): array
    {
        $waiting = static::getResource()::getEloquentQuery()->where('status', ScoreAdjustmentBatch::PENDING)->count();

        return [
            'waiting' => Tab::make('Waiting for a decision')
                ->badge($waiting > 0 ? $waiting : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', ScoreAdjustmentBatch::PENDING)),
            'self_approved' => Tab::make('Self-approved fail → pass')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('self_approved', true)),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'waiting';
    }

    protected function getHeaderActions(): array
    {
        $canRequest = fn (): bool => auth()->user()->can('create', ScoreAdjustmentBatch::class);

        return [
            Action::make('requestCorrection')
                ->label('Request correction')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->visible($canRequest)
                ->modalWidth('2xl')
                ->modalDescription('Changes one student\'s mark once it is approved. Approving turns a fail into a pass only with a second person.')
                ->modalSubmitActionLabel('Request')
                ->schema(fn (): array => ScoreAdjustmentResource::correctionFields())
                ->action(function (array $data, Action $action): void {
                    $registration = ScoreAdjustmentResource::registration($data['course_registration_id'] ?? null, $data['student_id'] ?? null);
                    $assessment = $registration === null ? null : Assessment::query()->where('course_id', $registration->course_id)->find($data['assessment_id']);

                    $this->request(fn (ManageScoreAdjustments $adjustments): ScoreAdjustmentBatch => $adjustments->requestCorrection(
                        $registration ?? throw new DomainException('Choose a course the student is registered for.'),
                        $assessment ?? throw new DomainException('Choose an assessment of that course.'),
                        (string) $data['new_score'],
                        $data['reason'],
                        auth()->user(),
                    ), 'Correction requested', $action);
                }),
            Action::make('requestModeration')
                ->label('Request moderation')
                ->icon(Heroicon::OutlinedAdjustmentsVertical)
                ->color('gray')
                ->visible($canRequest)
                ->modalWidth('3xl')
                ->modalDescription('Adds marks to (or takes them from) course totals once approved, within the result policy\'s largest moderation. The marks themselves stay; it is applied when results are compiled.')
                ->modalSubmitActionLabel('Request')
                ->schema(fn (): array => ScoreAdjustmentResource::moderationFields())
                ->action(function (array $data, Action $action): void {
                    $schoolId = auth()->user()->school_id;

                    $this->request(fn (ManageScoreAdjustments $adjustments): ScoreAdjustmentBatch => $adjustments->requestModeration(
                        Course::query()->where('school_id', $schoolId)->findOrFail($data['course_id']),
                        AcademicSession::query()->where('school_id', $schoolId)->findOrFail($data['academic_session_id']),
                        (string) $data['delta'],
                        $data['who'] === 'chosen' ? array_map('intval', $data['registration_ids'] ?? []) : null,
                        $data['reason'],
                        auth()->user(),
                    ), 'Moderation requested', $action);
                }),
            Action::make('moderateAndApprove')
                ->label('Moderate and approve')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('gray')
                ->visible(fn (): bool => $canRequest() && auth()->user()->isAdmin())
                ->modalWidth('3xl')
                ->modalDescription('Asks for the moderation and approves it yourself in one step; both are recorded. It goes on the course totals the next time results are compiled. Refused while results it changes are finalized.')
                ->modalSubmitActionLabel('Moderate and approve')
                ->schema(fn (): array => ScoreAdjustmentResource::moderationFields(approveNow: true))
                ->action(function (array $data, Action $action): void {
                    $schoolId = auth()->user()->school_id;

                    $this->request(fn (ManageScoreAdjustments $adjustments): ScoreAdjustmentBatch => $adjustments->moderateAndApprove(
                        Course::query()->where('school_id', $schoolId)->findOrFail($data['course_id']),
                        AcademicSession::query()->where('school_id', $schoolId)->findOrFail($data['academic_session_id']),
                        (string) $data['delta'],
                        $data['who'] === 'chosen' ? array_map('intval', $data['registration_ids'] ?? []) : null,
                        $data['reason'],
                        auth()->user(),
                    ), 'Moderation approved', $action);
                }),
        ];
    }

    /**
     * @param  callable(ManageScoreAdjustments): ScoreAdjustmentBatch  $request
     */
    protected function request(callable $request, string $done, Action $action): void
    {
        try {
            $batch = $request(app(ManageScoreAdjustments::class));
        } catch (DomainException $exception) {
            Notification::make()->danger()->title('Not requested')->body($exception->getMessage())->persistent()->send();
            $action->halt();

            return;
        }

        Notification::make()->success()->title($done)->send();
        $this->redirect(static::getResource()::getUrl('view', ['record' => $batch]));
    }
}
