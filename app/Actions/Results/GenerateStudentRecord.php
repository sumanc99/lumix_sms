<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\Attempt;
use App\Actions\Results\Engine\ClassificationResolver;
use App\Actions\Results\Engine\OutstandingCourses;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Models\CourseResult;
use App\Models\OpeningBalanceFailedCourse;
use App\Models\ResultCompilation;
use App\Models\SemesterResult;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * One student's cumulative record: what they brought from before Lumix
 * (the opening-balance line), then every compiled semester in order with its
 * courses, the semester's figures and the cumulative ones, and where they
 * stand now (CGPA, the class it falls in, courses still outstanding).
 */
class GenerateStudentRecord
{
    public function pdf(Student $student): DomPdf
    {
        return Pdf::loadView('pdf.student-record', $this->data($student))
            ->setPaper('a4')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    public function data(Student $student): array
    {
        $student->loadMissing(['department.school', 'openingBalance.failedCourses.course']);
        $point = fn (mixed $value): ?string => $value === null ? null : number_format((float) $value, 2);
        $mark = fn (mixed $value): string => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        $semesters = SemesterResult::query()
            ->where('student_id', $student->id)
            ->with(['academicSession', 'compilation', 'courseResults'])
            ->orderBy('semester_order')
            ->get();

        $opening = $student->openingBalance;
        $latest = $semesters->last();
        $snapshot = $latest !== null ? PolicySnapshot::fromArray($latest->compilation->policy_snapshot) : null;

        $attempts = CourseResult::query()->where('student_id', $student->id)->get()->map(fn (CourseResult $course): Attempt => $course->toAttempt())->all();
        $outstanding = (new OutstandingCourses)->of([...($opening?->toEngine()->failedCourses ?? []), ...$attempts], $snapshot?->failedElectivesOutstanding ?? true);
        $cgpa = $latest?->cgpa ?? $opening?->computed_cgpa;
        $class = $snapshot !== null && $cgpa !== null ? (new ClassificationResolver)->resolve($snapshot->classes, Scaled::parse((string) $cgpa, Scaled::POINT))?->label : null;

        return [
            'schoolName' => $student->department->school->name,
            'logo' => $student->department->school->logoDataUri(),
            'student' => [
                'name' => $student->name,
                'matric' => $student->matric_number,
                'department' => $student->department->labelWithProgramme(),
                'level' => $student->level,
                'entry' => trim(($student->entry_level_code ?? '').' '.($student->entry_academic_year ?? '')) ?: '—',
                'status' => ucfirst($student->academic_status),
            ],
            'opening' => $opening === null ? null : [
                'ctcr' => $opening->ctcr,
                'ctce' => $opening->ctce,
                'ctgp' => $point($opening->ctgp),
                'cgpa' => $point($opening->computed_cgpa),
                'outstanding' => $opening->failedCourses->map(fn (OpeningBalanceFailedCourse $course): string => $course->course_code)->all(),
            ],
            'semesters' => $semesters->map(fn (SemesterResult $result): array => [
                'session' => $result->academicSession->name,
                'level' => $result->level_code,
                'final' => $result->compilation->status === ResultCompilation::FINALIZED,
                'status' => ResultCompilation::STATUSES[$result->compilation->status] ?? $result->compilation->status,
                'courses' => $result->courseResults->map(fn (CourseResult $course): array => [
                    'code' => $course->course_code,
                    'title' => $course->course_title,
                    'units' => $course->credit_units,
                    'score' => $mark($course->rounded_score),
                    'grade' => $course->grade,
                    'point' => $point($course->grade_point),
                    'pass' => $course->is_pass,
                    'carryover' => $course->is_carryover,
                ])->all(),
                'tcr' => $result->tcr, 'tce' => $result->tce, 'tgp' => $point($result->tgp), 'gpa' => $point($result->gpa),
                'ctcr' => $result->ctcr, 'ctce' => $result->ctce, 'ctgp' => $point($result->ctgp), 'cgpa' => $point($result->cgpa),
                'standing' => $result->standing,
                'restated' => $result->restatements()->exists(),
            ])->all(),
            'now' => [
                'cgpa' => $point($cgpa),
                'class' => $class,
                'outstanding' => array_map(fn (Attempt $attempt): string => $attempt->code, $outstanding),
            ],
            'printedOn' => now()->format('j F Y'),
        ];
    }

    public static function fileName(Student $student): string
    {
        return str("academic-record {$student->matric_number} {$student->name}")->slug()->append('.pdf')->toString();
    }
}
