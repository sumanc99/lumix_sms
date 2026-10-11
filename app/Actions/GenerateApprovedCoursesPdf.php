<?php

namespace App\Actions;

use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Level;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use DomainException;

/**
 * Builds a student's official record of their approved courses for one
 * session (semester). The student, session and courses all come from the
 * student's own course list, so it can only ever describe that student, and
 * only courses whose registration has been approved (by the Admin).
 * The school's name and logo come from its record.
 */
class GenerateApprovedCoursesPdf
{
    public function handle(CourseRegistrationSubmission $submission): DomPdf
    {
        return Pdf::loadView('pdf.approved-courses', $this->viewData($submission))
            ->setPaper('a4')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(CourseRegistrationSubmission $submission): array
    {
        if ($submission->status !== CourseRegistrationSubmission::APPROVED) {
            throw new DomainException('Only an approved course registration can be printed.');
        }

        $student = $submission->student->loadMissing(['school', 'faculty', 'department']);
        $session = $submission->academicSession;
        $school = $student->school;
        $levelName = Level::optionsForSchool($student->school_id)[$student->level] ?? ($student->level ?: '—');

        $courses = $submission->registrations()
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
            ]);

        $approver = $submission->reviewer;

        return [
            'schoolName' => $school->name,
            'logo' => $school->logoDataUri(),
            'studentName' => $student->name,
            'matricNumber' => $student->matric_number,
            'faculty' => $student->faculty?->name ?? '—',
            'department' => $student->department?->labelWithProgramme() ?? '—',
            'level' => $levelName,
            'session' => $session->name,
            'semester' => $session->semester ? ucfirst($session->semester).' Semester' : '—',
            'courses' => $courses,
            'totalUnits' => $courses->sum('units'),
            'approvedOn' => ($submission->reviewed_at ?? now())->format('j F Y'),
            'printedOn' => now()->format('j F Y'),
            'approverName' => $approver?->name,
            'signatureImage' => $this->approverSignatureFor($approver),
        ];
    }

    /**
     * The approving Admin's signature as an inline image for the signature
     * area, or null to leave the space blank for signing by hand. The
     * document already shows an image here when one is returned, so storing
     * signatures on users later only means returning them from this method
     * (as a data URI, like the school logo) - the layout does not change.
     */
    protected function approverSignatureFor(?User $approver): ?string
    {
        return null;
    }

    public static function fileName(CourseRegistrationSubmission $submission): string
    {
        return str("approved-courses {$submission->student->matric_number} {$submission->academicSession->name}")->slug()->append('.pdf')->toString();
    }
}
