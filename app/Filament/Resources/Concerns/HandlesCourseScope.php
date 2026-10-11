<?php

namespace App\Filament\Resources\Concerns;

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use Illuminate\Validation\ValidationException;

/**
 * A course is a department course or a faculty elective. The form's `scope`
 * and `eligible_departments` fields are not columns: they are turned into
 * the right department/faculty ids before the course is saved, and the
 * eligible departments are stored afterwards. Everything is checked against
 * the Admin's own school on the server.
 */
trait HandlesCourseScope
{
    /** @var array<int, int>|null */
    protected ?array $eligibleDepartmentIds = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function extractScope(array $data): array
    {
        $scope = $data['scope'] ?? Course::SCOPE_DEPARTMENT;
        $schoolId = auth()->user()->school_id;
        $eligible = array_values(array_unique(array_map('intval', (array) ($data['eligible_departments'] ?? []))));

        unset($data['scope'], $data['eligible_departments']);

        // derived from the department or faculty once the course is saved
        unset($data['programme_type']);

        if ($scope === Course::SCOPE_DEPARTMENT) {
            // the faculty follows the department
            $data['faculty_id'] = null;
            $eligible = [];
        } else {
            $data['department_id'] = null;

            $facultyExists = Faculty::query()->where('school_id', $schoolId)->whereKey($data['faculty_id'] ?? null)->exists();

            if (! $facultyExists) {
                throw ValidationException::withMessages(['data.faculty_id' => 'Choose a faculty of your school.']);
            }
        }

        if ($eligible !== []) {
            $valid = Department::query()
                ->where('school_id', $schoolId)
                ->where('faculty_id', $data['faculty_id'])
                ->whereIn('id', $eligible)
                ->count();

            if ($valid !== count($eligible)) {
                throw ValidationException::withMessages(['data.eligible_departments' => 'Choose departments of your school that belong to the selected faculty.']);
            }
        }

        $this->eligibleDepartmentIds = $eligible;

        return $data;
    }

    protected function syncEligibleDepartments(): void
    {
        $course = $this->getRecord();

        if ($course->scope === Course::SCOPE_DEPARTMENT) {
            $course->eligibleDepartments()->detach();

            return;
        }

        $course->setEligibleDepartments($this->eligibleDepartmentIds ?? []);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function fillScope(array $data): array
    {
        $course = $this->getRecord();

        $data['scope'] = $course->scope;
        $data['eligible_departments'] = $course->eligibleDepartments()->pluck('departments.id')->all();

        return $data;
    }
}
