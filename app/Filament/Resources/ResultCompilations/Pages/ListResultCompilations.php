<?php

namespace App\Filament\Resources\ResultCompilations\Pages;

use App\Actions\Results\CompileResultBatch;
use App\Filament\Resources\ResultCompilations\ResultCompilationResource;
use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\ResultCompilation;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListResultCompilations extends ListRecords
{
    protected static string $resource = ResultCompilationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('compile')
                ->label('Compile results')
                ->icon(Heroicon::OutlinedCalculator)
                ->visible(fn (): bool => auth()->user()->can('create', ResultCompilation::class))
                ->modalWidth('3xl')
                ->modalDescription('Works out every student\'s course grades, semester GPA and CGPA for one session, department and level, with the result policy in force. Compiling again (before submitting) replaces the results.')
                ->modalSubmitActionLabel('Compile')
                ->schema(fn (): array => ResultCompilationResource::compileFields())
                ->action(function (array $data): void {
                    $schoolId = auth()->user()->school_id;

                    try {
                        $batch = app(CompileResultBatch::class)->handle(
                            AcademicSession::query()->where('school_id', $schoolId)->findOrFail($data['academic_session_id']),
                            Department::query()->where('school_id', $schoolId)->findOrFail($data['department_id']),
                            $data['level_code'],
                            auth()->user(),
                        );
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->title('Not compiled')->body($exception->getMessage())->persistent()->send();

                        return;
                    }

                    Notification::make()->success()->title('Results compiled for '.$batch->semesterResults()->count().' student(s)')->send();
                    $this->redirect(static::getResource()::getUrl('view', ['record' => $batch]));
                }),
        ];
    }
}
