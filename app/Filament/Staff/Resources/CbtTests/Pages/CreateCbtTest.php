<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Actions\ImportCbtQuestions;
use App\Filament\Staff\Resources\CbtTests\CbtTestActions;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\AcademicSession;
use App\Models\CbtTest;
use App\Models\Course;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

class CreateCbtTest extends CreateRecord
{
    protected static string $resource = CbtTestResource::class;

    #[Url(as: 'course')]
    public ?int $courseId = null;

    public function mount(): void
    {
        parent::mount();

        if ($this->courseId) {
            $this->form->fill(['course_id' => $this->courseId]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return CbtTestResource::getUrl('list', ['course' => $this->getRecord()->course_id]);
    }

    /** Path of the uploaded questions file, imported once the CBT exists. */
    protected ?string $questionsFile = null;

    protected function getHeaderActions(): array
    {
        return [
            CbtTestActions::downloadTemplate(),
        ];
    }

    protected function afterCreate(): void
    {
        if (! $this->questionsFile) {
            return;
        }

        try {
            $summary = app(ImportCbtQuestions::class)->handle($this->getRecord(), auth()->user(), $this->questionsFile);
        } catch (DomainException $exception) {
            Notification::make()->danger()->persistent()
                ->title('The CBT was saved, but the questions file was not imported')
                ->body($exception->getMessage().' Open the CBT and use "Import questions" to try again.')
                ->send();

            return;
        } finally {
            Storage::disk('local')->delete($this->questionsFile);
        }

        CbtTestActions::reportImport($summary);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // not a column: kept aside and imported in afterCreate()
        $this->questionsFile = $data['questions_file'] ?? null;
        unset($data['questions_file']);

        $user = auth()->user();
        $course = Course::query()->findOrFail($data['course_id']);

        // not a form field: the author is always the signed-in Admin/Exam Officer
        if ($course->school_id !== $user->school_id) {
            throw ValidationException::withMessages(['data.course_id' => 'You can only write a CBT for a course of your own school.']);
        }

        $session = AcademicSession::query()->where('school_id', $course->school_id)->find($data['academic_session_id']);

        if (! $session) {
            throw ValidationException::withMessages(['data.academic_session_id' => 'Choose an academic session of your own school.']);
        }

        return $data + [
            'created_by' => $user->id,
            'status' => CbtTest::DRAFT,
        ];
    }
}
