<?php

namespace App\Actions;

use App\Models\CbtAccessCode;
use App\Models\CbtTest;
use App\Models\CourseRegistration;
use App\Models\Student;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Generates (or tops up) the access codes for every student eligible to take
 * a CBT, in one go, so an Exam Officer can print or read them out in the
 * hall. Only students who don't already have an activated or used code are
 * touched - running this again after new registrations come in just fills
 * in the gaps, it never disturbs a code a student has already started with.
 *
 * Returns the plaintext codes for the one response that shows them; nothing
 * but each code's hash is ever persisted.
 */
class IssueCbtAccessCodes
{
    /**
     * @return array<string, mixed>
     */
    public function handle(CbtTest $cbt, User $by): array
    {
        Gate::forUser($by)->authorize('issueAccessCodes', $cbt);

        $students = Student::query()
            ->whereIn('id', CourseRegistration::query()
                ->where('course_id', $cbt->course_id)
                ->where('academic_session_id', $cbt->academic_session_id)
                ->where('status', 'approved')
                ->select('student_id'))
            ->orderBy('name')
            ->get();

        if ($students->isEmpty()) {
            throw new DomainException('No student is registered and approved for this course and session yet.');
        }

        $rows = DB::transaction(function () use ($cbt, $students, $by): array {
            $rows = [];

            foreach ($students as $student) {
                $issued = CbtAccessCode::issueFor($cbt, $student, $by, $cbt->ends_at);

                if ($issued === null) {
                    continue; // already activated or used - leave it alone
                }

                $rows[] = [
                    'matric' => $student->matric_number,
                    'name' => $student->name,
                    'code' => $issued['plaintext'],
                ];
            }

            return $rows;
        });

        $course = $cbt->course;
        $school = $course->school;

        return [
            'schoolName' => $school->name,
            'logo' => $school->logoDataUri(),
            'cbtTitle' => $cbt->title,
            'type' => $cbt->type === CbtTest::TYPE_EXAM ? 'Exam' : 'Test',
            'courseCode' => $course->code,
            'courseTitle' => $course->title,
            'session' => $cbt->academicSession->name,
            'rows' => $rows,
            'eligible' => $students->count(),
            'generatedOn' => now()->format('j F Y, H:i'),
            'generatedBy' => $by->name,
        ];
    }

    /**
     * @param  array<string, mixed>  $sheet
     */
    public static function fileName(array $sheet, string $extension): string
    {
        return str("cbt-access-codes {$sheet['courseCode']} {$sheet['cbtTitle']}")->slug()->append('.'.$extension)->toString();
    }
}
