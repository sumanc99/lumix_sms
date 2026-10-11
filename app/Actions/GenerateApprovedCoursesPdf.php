<?php

namespace App\Actions;

use App\Models\AcademicSession;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Level;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * Builds a student's official record of approved courses for one academic
 * year - one section per semester (First, and Second if the given session
 * has one linked by academic_year). A semester with no approved list yet
 * still gets a section, just with a "not yet approved" note instead of a
 * course table. The school's name and logo come from its record. One
 * signature space is printed at the end, for the department's HOD to sign
 * by hand - not tied to whoever approved the list in the system.
 */
class GenerateApprovedCoursesPdf
{
    public function handle(Student $student, AcademicSession $session): DomPdf
    {
        return Pdf::loadView('pdf.approved-courses', $this->viewData($student, $session))
            ->setPaper('a4')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(Student $student, AcademicSession $session): array
    {
        $student->loadMissing(['school', 'faculty', 'department']);
        $school = $student->school;
        $levelName = Level::optionsForSchool($student->school_id)[$student->level] ?? ($student->level ?: '—');

        $sessions = collect([$session, $session->siblingSemester()])
            ->filter()
            ->sortBy('semester')
            ->values();

        $semesters = $sessions->map(fn (AcademicSession $s) => $this->semesterData($student, $s));

        return [
            'schoolName' => $school->name,
            'logo' => $school->logoDataUri(),
            'studentName' => $student->name,
            'matricNumber' => $student->matric_number,
            'faculty' => $student->faculty?->name ?? '—',
            'department' => $student->department?->labelWithProgramme() ?? '—',
            'level' => $levelName,
            'academicYear' => $session->academic_year ?? $session->name,
            'semesters' => $semesters,
            'printedOn' => now()->format('j F Y'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function semesterData(Student $student, AcademicSession $session): array
    {
        $submission = CourseRegistrationSubmission::query()
            ->where('student_id', $student->id)
            ->where('academic_session_id', $session->id)
            ->first();

        $approved = $submission?->status === CourseRegistrationSubmission::APPROVED;

        $courses = $approved
            ? $submission->registrations()
                ->where('status', 'approved')
                ->with('course')
                ->get()
                ->sortBy(fn (CourseRegistration $registration): string => $registration->course->code)
                ->values()
                ->map(fn (CourseRegistration $registration): array => [
                    'code' => $registration->course->code,
                    'title' => $registration->course->title,
                    'units' => (int) $registration->course->credit_units,
                    'type' => match (true) {
                        $registration->is_carryover => 'Carryover',
                        (bool) $registration->course->is_elective => 'Elective',
                        default => 'Core',
                    },
                ])
            : collect();

        return [
            'label' => $session->semester ? ucfirst($session->semester).' Semester' : $session->name,
            'sessionName' => $session->name,
            'approved' => $approved,
            'courses' => $courses,
            'totalUnits' => $courses->sum('units'),
        ];
    }

    public static function fileName(Student $student, AcademicSession $session): string
    {
        $year = $session->academic_year ?? $session->name;

        return str("approved-courses {$student->matric_number} {$year}")->slug()->append('.pdf')->toString();
    }
}
