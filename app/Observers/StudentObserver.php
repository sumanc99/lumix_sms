<?php

namespace App\Observers;

use App\Models\AcademicSession;
use App\Models\CourseRegistrationSubmission;
use App\Models\Student;
use App\Models\StudentLevelHistory;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Auth;

/**
 * As soon as a student is given a level (set for the first time, or changed
 * to a new one), their department's core courses for that level are added to
 * their draft - in the current session, and in its other-semester sibling
 * too if the two are linked by academic_year, so both halves of the year are
 * covered at once. This only allocates; it does not approve, so the list
 * stays editable and the student can still add their own electives before
 * submitting it for review. Only draft or rejected lists are touched; a list
 * already submitted and awaiting review is left as it is. Nothing happens
 * without a signed-in Admin or Exam Officer (e.g. a seeder or factory
 * creating students directly). Students who are not active (graduated or
 * withdrawn) get nothing allocated.
 *
 * Every level set or change, from anywhere, is also written to
 * student_level_histories.
 */
class StudentObserver
{
    public function created(Student $student): void
    {
        if (filled($student->level)) {
            $this->levelSet($student, null);
        }
    }

    /**
     * Not saved(): wasRecentlyCreated stays true on the instance after it is
     * created, so a later save of the same object would look like a new
     * student. updated() only runs for real updates.
     */
    public function updated(Student $student): void
    {
        if ($student->wasChanged('level')) {
            $this->levelSet($student, $student->getOriginal('level'));
        }
    }

    private function levelSet(Student $student, ?string $from): void
    {
        $this->recordLevelChange($student, $from);

        if (blank($student->level) || $student->department_id === null || ! $student->isActive()) {
            return;
        }

        if (! Auth::guard('web')->user() instanceof User) {
            return;
        }

        $current = AcademicSession::currentFor($student->school_id);

        if (! $current) {
            return;
        }

        foreach (array_filter([$current, $current->siblingSemester()]) as $session) {
            $this->allocate($student, $session);
        }
    }

    private function recordLevelChange(Student $student, ?string $from): void
    {
        $user = Auth::guard('web')->user();

        StudentLevelHistory::create([
            'school_id' => $student->school_id,
            'student_id' => $student->id,
            'from_level_code' => $from,
            'to_level_code' => $student->level,
            'academic_year' => AcademicSession::currentFor($student->school_id)?->academic_year,
            'promotion_decision_id' => $student->levelChangePromotionDecisionId,
            'changed_by' => $user instanceof User ? $user->name : 'System',
            'user_id' => $user instanceof User ? $user->id : null,
            'reason' => $student->levelChangeReason,
            'changed_at' => now(),
        ]);

        $student->levelChangeReason = null;
        $student->levelChangePromotionDecisionId = null;
    }

    private function allocate(Student $student, AcademicSession $session): void
    {
        $submission = CourseRegistrationSubmission::forStudent($student, $session);

        try {
            $submission->allocateCoreCourses();
        } catch (DomainException) {
            // submitted and awaiting review - leave it for the reviewer
        }
    }
}
