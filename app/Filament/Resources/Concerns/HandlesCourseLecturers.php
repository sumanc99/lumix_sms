<?php

namespace App\Filament\Resources\Concerns;

/**
 * Course lecturers are stored per session, not as a plain relationship, so
 * the form's `lecturers` field is taken out of the saved data and applied to
 * the current session after the course is saved.
 */
trait HandlesCourseLecturers
{
    /** @var array<int, int|string>|null */
    protected ?array $lecturerIds = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function extractLecturers(array $data): array
    {
        $this->lecturerIds = array_key_exists('lecturers', $data) ? (array) $data['lecturers'] : null;
        unset($data['lecturers']);

        return $data;
    }

    protected function syncLecturers(): void
    {
        if ($this->lecturerIds !== null) {
            $this->getRecord()->assignLecturers($this->lecturerIds);
        }
    }
}
