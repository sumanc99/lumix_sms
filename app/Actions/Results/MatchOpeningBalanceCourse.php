<?php

namespace App\Actions\Results;

use App\Models\Course;
use App\Models\OpeningBalanceFailedCourse;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * Which Lumix course an opening-balance course code means for a student,
 * only when it is certain: exactly one course of the student's own
 * department, or a shared course open to it, with that code (compared
 * without spaces or case). Otherwise it says why not and lists candidates:
 * the one course of another department, the several courses with the code,
 * or (none at all) the department's courses with the same letters, which
 * are only ever suggestions.
 */
class MatchOpeningBalanceCourse
{
    /**
     * The school's courses grouped by normalised code, for match().
     *
     * @return Collection<string, Collection<int, Course>>
     */
    public function coursesByCode(int $schoolId): Collection
    {
        return Course::query()->where('school_id', $schoolId)->with(['eligibleDepartments:id', 'department'])->get()
            ->groupBy(fn (Course $course): string => OpeningBalanceFailedCourse::normalise($course->code));
    }

    /**
     * The one Lumix course a code means for this student, if it is certain.
     *
     * @param  Collection<string, Collection<int, Course>>  $byCode
     * @return array{course: ?Course, status: string, candidates: array<int, int>}
     */
    public function match(string $normalised, Student $student, Collection $byCode): array
    {
        $candidates = $byCode->get($normalised, collect());
        $department = $student->department;

        $own = $candidates->filter(fn (Course $course): bool => $course->programme_type === $department?->programme_type
            && ($course->department_id === $department?->id
                || ($course->department_id === null && $course->eligibleDepartments->contains('id', $department?->id))));

        if ($own->count() === 1) {
            return ['course' => $own->first(), 'status' => OpeningBalanceFailedCourse::MATCHED, 'candidates' => []];
        }

        if ($candidates->count() === 1) {
            return ['course' => null, 'status' => OpeningBalanceFailedCourse::OTHER_DEPARTMENT, 'candidates' => [$candidates->first()->id]];
        }

        if ($candidates->count() > 1) {
            return ['course' => null, 'status' => OpeningBalanceFailedCourse::AMBIGUOUS, 'candidates' => $candidates->pluck('id')->all()];
        }

        // no course with this code: offer the department's courses with the same letters, never applied
        $prefix = preg_replace('/[^A-Z].*$/', '', $normalised) ?? '';
        $suggestions = $prefix === '' ? collect() : $byCode->flatten()->filter(fn (Course $course): bool => $course->department_id === $department?->id
            && str_starts_with(OpeningBalanceFailedCourse::normalise($course->code), $prefix));

        return ['course' => null, 'status' => OpeningBalanceFailedCourse::NOT_FOUND, 'candidates' => $suggestions->sortBy('code')->take(5)->pluck('id')->values()->all()];
    }
}
