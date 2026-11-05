<?php

namespace App\Filament\Resources\GradingSchemes\Pages;

use App\Actions\Results\Engine\GradeCalculator;
use App\Actions\Results\Engine\Scaled;
use App\Actions\Results\SaveGradingScheme;
use App\Filament\Resources\GradingSchemes\GradingSchemeResource;
use App\Models\GradingScheme;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class EditGradingScheme extends EditRecord
{
    protected static string $resource = GradingSchemeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testScore')
                ->label('Test a score')
                ->icon(Heroicon::OutlinedBeaker)
                ->color('gray')
                ->modalDescription('Shows how a course score is graded with this scheme as last saved: rounded first, then matched to a band.')
                ->modalSubmitActionLabel('Grade it')
                ->schema([
                    TextInput::make('score')->required()->autofocus(),
                ])
                ->action(function (array $data): void {
                    /** @var GradingScheme $scheme */
                    $scheme = $this->getRecord();
                    $scale = $scheme->toScale();

                    try {
                        $result = (new GradeCalculator($scale))->grade((string) $data['score']);
                    } catch (InvalidArgumentException|DomainException $exception) {
                        Notification::make()->warning()->title($exception->getMessage())->send();

                        return;
                    }

                    $band = $result->band;

                    Notification::make()->info()
                        ->title("{$data['score']} is rounded to ".Scaled::format($result->roundedScore, Scaled::SCORE, $scale->scorePrecision).": grade {$band->label}")
                        ->body(Scaled::format($band->gradePoint, Scaled::POINT).' grade point, '.($band->isPass ? 'a pass' : 'a fail').($band->remark ? " ({$band->remark})" : '').'.')
                        ->persistent()
                        ->send();
                }),
            // the policy refuses one a result policy version uses; show why instead of hiding it
            DeleteAction::make()
                ->authorizationTooltip(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var GradingScheme $scheme */
        $scheme = $this->getRecord();

        return [...$data, ...app(SaveGradingScheme::class)->current($scheme), 'values_confirmed' => false];
    }

    /**
     * Saved through SaveGradingScheme, which checks the whole scheme and keeps
     * or clears the confirmation.
     *
     * @param  GradingScheme  $record
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveGradingScheme::class)->handle($record->school_id, $record, $data, (bool) ($data['values_confirmed'] ?? false), auth()->user());
        } catch (InvalidArgumentException|DomainException $exception) {
            Notification::make()->danger()->title('The scheme was not saved')->body($exception->getMessage())->persistent()->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }
}
