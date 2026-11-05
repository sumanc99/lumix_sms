<?php

namespace App\Filament\Resources\CourseEquivalenceGroups\Pages;

use App\Actions\Results\ManageCourseEquivalences;
use App\Filament\Resources\CourseEquivalenceGroups\CourseEquivalenceGroupResource;
use App\Models\Course;
use App\Models\Department;
use DomainException;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateCourseEquivalenceGroup extends CreateRecord
{
    protected static string $resource = CourseEquivalenceGroupResource::class;

    protected static ?string $title = 'New course equivalence';

    /**
     * Opened from a course's page, that course is picked already.
     */
    protected function fillForm(): void
    {
        $course = Course::query()->where('school_id', auth()->user()->school_id)->find(request()->integer('course'));

        $this->form->fill($course !== null ? [
            'programme_type' => $course->programme_type,
            'course_ids' => [$course->id],
            'name' => $course->title,
        ] : []);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('e.g. GST101 Use of English'),
                Select::make('programme_type')
                    ->label('Programme')
                    ->options(Department::PROGRAMME_TYPES)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('course_ids', [])),
                Select::make('course_ids')
                    ->label('Courses that count as the same')
                    ->multiple()
                    ->searchable()
                    ->options(fn (Get $get): array => CourseEquivalenceGroupResource::availableCourses($get('programme_type')))
                    ->minItems(2)
                    ->required()
                    ->helperText('Only courses of the chosen programme that are in no other group are listed.'),
                Textarea::make('reason')
                    ->label('Why they count as the same')
                    ->required()
                    ->rows(3),
            ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ManageCourseEquivalences::class)->create(auth()->user()->school_id, $data['name'], $data['programme_type'], $data['course_ids'], $data['reason'], auth()->user());
        } catch (DomainException $exception) {
            Notification::make()->danger()->title('The group was not created')->body($exception->getMessage())->persistent()->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    protected function getRedirectUrl(): string
    {
        return CourseEquivalenceGroupResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
