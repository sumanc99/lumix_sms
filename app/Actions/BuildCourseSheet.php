<?php

namespace App\Actions;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Level;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Gate;

/**
 * Gathers what an attendance or CA sheet is about: the course, the school's
 * current session and its approved students. Students come from the existing
 * course registrations (approved, for this course and session), so the sheet
 * only ever lists students the Admin approved for that course. Only the
 * Admin or Exam Officer of the course's own school may generate it; anything
 * else is refused here too, not only in the UI.
 */
class BuildCourseSheet
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Course $course, User $preparedBy): array
    {
        Gate::forUser($preparedBy)->authorize('generateSheets', $course);

        $session = AcademicSession::currentFor($course->school_id)
            ?? throw new DomainException('There is no current academic session, so there are no registered students to list.');

        $school = $course->school;

        $students = CourseRegistration::query()
            ->where('course_id', $course->id)
            ->where('academic_session_id', $session->id)
            ->where('status', 'approved')
            ->with('student.department')
            ->get()
            ->map(fn (CourseRegistration $registration): array => [
                'name' => $registration->student->name,
                'matric' => $registration->student->matric_number,
                'department' => $registration->student->department?->name ?? '—',
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        [$faculty, $department] = match ($course->scope) {
            Course::SCOPE_DEPARTMENT => [$course->faculty?->name ?? '—', $course->department->name],
            Course::SCOPE_FACULTY => [$course->faculty?->name ?? '—', 'Faculty elective (shared)'],
            default => ['All faculties', 'School-wide elective'],
        };

        return [
            'schoolName' => $school->name,
            'logo' => $school->logoDataUri(),
            'faculty' => $faculty,
            'department' => $department,
            'courseCode' => $course->code,
            'courseTitle' => $course->title,
            'preparedByName' => $preparedBy->name,
            'session' => $session->name,
            'semester' => $session->semester ? ucfirst($session->semester).' Semester' : '—',
            'level' => Level::optionsForSchool($course->school_id)[$course->level_code] ?? ($course->level_code ?: '—'),
            // students of a shared elective come from several departments, so show theirs
            'showDepartment' => $course->scope !== Course::SCOPE_DEPARTMENT,
            'students' => $students,
            'printedOn' => now()->format('j F Y'),
        ];
    }

    public static function fileName(string $kind, array $sheet, string $extension): string
    {
        return str("{$kind} {$sheet['courseCode']} {$sheet['session']}")->slug()->append('.'.$extension)->toString();
    }
}
