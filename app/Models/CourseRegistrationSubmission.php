<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * A student's whole course list for one session (semester), and the
 * workflow it moves through: draft -> submitted -> approved, or back to the
 * student as rejected. Registrations are only editable while it is a draft
 * or rejected; approval by the Admin locks the list.
 */
class CourseRegistrationSubmission extends Model
{
    use HasFactory;

    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $attributes = [
        'status' => self::DRAFT,
    ];

    protected $fillable = [
        'student_id', 'academic_session_id', 'status', 'submitted_at',
        'reviewed_by', 'reviewed_at', 'rejection_reason',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * The registrations that make up this list (same student and session).
     *
     * @return Builder<CourseRegistration>
     */
    public function registrations(): Builder
    {
        return CourseRegistration::query()
            ->where('student_id', $this->student_id)
            ->where('academic_session_id', $this->academic_session_id);
    }

    public static function forStudent(Student $student, AcademicSession $session): self
    {
        return static::firstOrCreate([
            'student_id' => $student->id,
            'academic_session_id' => $session->id,
        ]);
    }

    /**
     * Allocates core courses to every active student of a department
     * (optionally just one level) for a session. Lists that are already submitted or
     * approved are left alone.
     *
     * @return array{students: int, courses: int}
     */
    public static function allocateForDepartment(Department $department, AcademicSession $session, ?string $levelCode = null): array
    {
        $students = Student::query()
            ->where('school_id', $department->school_id)
            ->where('department_id', $department->id)
            ->whereNotNull('level')
            ->where('academic_status', Student::ACTIVE)
            ->when($levelCode !== null, fn (Builder $query) => $query->where('level', $levelCode))
            ->get();

        $touched = 0;
        $courses = 0;

        foreach ($students as $student) {
            $submission = static::forStudent($student, $session);

            if (! $submission->isEditable()) {
                continue;
            }

            $added = $submission->allocateCoreCourses();
            $courses += $added;
            $touched += $added > 0 ? 1 : 0;
        }

        return ['students' => $touched, 'courses' => $courses];
    }

    /**
     * The Admin's one-click path: for every active student of a department (optionally
     * one level), registers and immediately approves their department's core
     * courses at their level this semester - with no submit or separate
     * review step. Electives are not included; the caller is the approval.
     * Safe to re-run after a new core course is added: an already-approved
     * list is revisited and just the new course is added and approved into
     * it, leaving the rest of the list untouched. A list already submitted
     * and awaiting review is approved outright (whatever is pending on it,
     * core or elective) rather than left for a separate review step.
     *
     * @return array{students: int, courses: int}
     */
    public static function allocateAndApproveForDepartment(Department $department, AcademicSession $session, User $approver, ?string $levelCode = null): array
    {
        $students = Student::query()
            ->where('school_id', $department->school_id)
            ->where('department_id', $department->id)
            ->whereNotNull('level')
            ->where('academic_status', Student::ACTIVE)
            ->when($levelCode !== null, fn (Builder $query) => $query->where('level', $levelCode))
            ->get();

        $touched = 0;
        $courses = 0;

        foreach ($students as $student) {
            $submission = static::forStudent($student, $session);

            if ($submission->status === self::SUBMITTED) {
                $pending = $submission->registrations()->where('status', 'pending')->count();
                $submission->approve($approver);
                $courses += $pending;
                $touched += $pending > 0 ? 1 : 0;

                continue;
            }

            $added = $submission->allocateAndApproveEligibleCourses($approver);
            $courses += $added;
            $touched += $added > 0 ? 1 : 0;
        }

        return ['students' => $touched, 'courses' => $courses];
    }

    /**
     * The pending registrations Admin bulk approval may touch: rows still
     * pending, on lists that have actually been submitted for the session,
     * for students of this department (and level, if given) in the
     * department's own school. Drafts, rejected lists and approved rows are
     * never included.
     *
     * @param  ?string  $levelCode  limit to this level; null = every level of the department
     * @param  array<int, int|string>|null  $courseIds  limit to these courses; null = every course
     * @return Builder<CourseRegistration>
     */
    public static function pendingRegistrationsFor(Department $department, ?string $levelCode, AcademicSession $session, ?array $courseIds = null): Builder
    {
        if ($session->school_id !== $department->school_id) {
            throw new DomainException('That session does not belong to this department\'s school.');
        }

        $submittedStudents = Student::query()
            ->select('students.id')
            ->where('students.school_id', $department->school_id)
            ->where('students.department_id', $department->id)
            ->when($levelCode !== null, fn (Builder $query) => $query->where('students.level', $levelCode))
            ->whereIn('students.id', static::query()
                ->select('student_id')
                ->where('academic_session_id', $session->id)
                ->where('status', self::SUBMITTED));

        return CourseRegistration::query()
            ->where('academic_session_id', $session->id)
            ->where('status', 'pending')
            ->whereIn('student_id', $submittedStudents)
            ->when($courseIds !== null, fn (Builder $query) => $query->whereIn('course_id', $courseIds));
    }

    /**
     * Approves those pending registrations in one set-based update (a fixed
     * handful of queries, however many students there are) and marks every
     * list that has nothing left pending as approved. Lists that still have
     * pending courses stay submitted.
     *
     * @param  ?string  $levelCode  limit to this level; null = every level of the department
     * @param  array<int, int|string>|null  $courseIds
     * @return array{registrations: int, students: int, completed: int}
     */
    public static function bulkApprove(User $reviewer, Department $department, ?string $levelCode, AcademicSession $session, ?array $courseIds = null): array
    {
        return DB::transaction(function () use ($reviewer, $department, $levelCode, $session, $courseIds): array {
            $pending = static::pendingRegistrationsFor($department, $levelCode, $session, $courseIds);

            $students = (clone $pending)->distinct()->pluck('student_id');

            if ($students->isEmpty()) {
                return ['registrations' => 0, 'students' => 0, 'completed' => 0];
            }

            $now = now();

            $approved = $pending->update([
                'status' => 'approved',
                'approved_by' => $reviewer->id,
                'approved_at' => $now,
            ]);

            $completed = static::query()
                ->where('academic_session_id', $session->id)
                ->where('status', self::SUBMITTED)
                ->whereIn('student_id', $students)
                ->whereNotExists(fn ($query) => $query
                    ->selectRaw('1')
                    ->from('course_registrations')
                    ->whereColumn('course_registrations.student_id', 'course_registration_submissions.student_id')
                    ->whereColumn('course_registrations.academic_session_id', 'course_registration_submissions.academic_session_id')
                    ->where('course_registrations.status', 'pending'))
                ->update([
                    'status' => self::APPROVED,
                    'reviewed_by' => $reviewer->id,
                    'reviewed_at' => $now,
                    'rejection_reason' => null,
                ]);

            return ['registrations' => $approved, 'students' => $students->count(), 'completed' => $completed];
        });
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::DRAFT, self::REJECTED], true);
    }

    /**
     * Copies the department's core courses for the student's level into the
     * draft. Returns how many were added; courses already on the list are skipped.
     */
    public function allocateCoreCourses(): int
    {
        $this->ensureEditable();

        $student = $this->student;

        // graduated or withdrawn students get nothing allocated, nor anyone whose results are compiled
        if (blank($student->level) || ! $student->isActive() || $this->resultsCompiled()) {
            return 0;
        }

        $added = 0;

        $courses = Course::query()
            ->where('school_id', $student->school_id)
            ->where('department_id', $student->department_id)
            ->where('level_code', $student->level)
            ->where('is_elective', false)
            ->tap(fn (Builder $query) => $this->limitToSessionSemester($query))
            ->get();

        foreach ($courses as $course) {
            if ($this->registrations()->where('course_id', $course->id)->exists()) {
                continue;
            }

            $this->createRegistration($course, 'allocated');
            $added++;
        }

        return $added;
    }

    /**
     * Registers this student for their department's core courses at their
     * level this semester - the same set allocateCoreCourses() adds - already
     * approved, no submit or review step. Electives are not included: they
     * are still the student's own choice. Courses already on the list are
     * skipped. Marks the whole list approved, so nothing is left half-done.
     * Unlike allocateCoreCourses(), this may also revisit an already-approved
     * list (to pick up a core course added after the first approval) - just
     * not one still submitted and awaiting the Admin's own review.
     */
    public function allocateAndApproveEligibleCourses(User $approver): int
    {
        $this->ensureNotAwaitingReview();

        $student = $this->student;

        // graduated or withdrawn students get nothing allocated, nor anyone whose results are compiled
        if (blank($student->level) || ! $student->isActive() || $this->resultsCompiled()) {
            return 0;
        }

        $courses = Course::query()
            ->where('school_id', $student->school_id)
            ->where('department_id', $student->department_id)
            ->where('level_code', $student->level)
            ->where('is_elective', false)
            ->tap(fn (Builder $query) => $this->limitToSessionSemester($query))
            ->whereNotIn('id', $this->registrations()->select('course_id'))
            ->get();

        $added = 0;

        foreach ($courses as $course) {
            $this->createRegistration($course, 'allocated', 'approved', $approver);
            $added++;
        }

        if ($added > 0) {
            $now = now();

            $this->update([
                'status' => self::APPROVED,
                'submitted_at' => $this->submitted_at ?? $now,
                'reviewed_by' => $approver->id,
                'reviewed_at' => $now,
                'rejection_reason' => null,
            ]);
        }

        return $added;
    }

    /**
     * Courses this student may still add: department courses of any
     * department in their school, plus the faculty and school-wide electives
     * open to their department, at their own level or a lower one (lower =
     * carryover), for this semester, and not already on the list.
     *
     * @return Builder<Course>
     */
    public function eligibleCourses(): Builder
    {
        $student = $this->student;
        $ranks = $this->levelRanks();
        $studentRank = $ranks[$student->level] ?? null;

        $allowedLevels = $studentRank === null
            ? []
            : array_keys(array_filter($ranks, fn (int $rank): bool => $rank <= $studentRank));

        return Course::query()
            ->where('school_id', $student->school_id)
            ->whereIn('level_code', $allowedLevels)
            ->availableToDepartment((int) $student->department_id)
            ->tap(fn (Builder $query) => $this->limitToSessionSemester($query))
            ->whereNotIn('id', $this->registrations()->select('course_id'))
            ->orderBy('code');
    }

    public function addCourse(Course $course): CourseRegistration
    {
        $this->ensureEditable();
        $this->ensureResultsNotCompiled();

        if (! $this->eligibleCourses()->whereKey($course->id)->exists()) {
            throw new DomainException('This course is not available for you to register this semester.');
        }

        return $this->createRegistration($course, 'self');
    }

    /**
     * An Admin attaches one elective a student is taking, already approved -
     * no self-service submit/review needed. Works whatever state the list is
     * in (even if already approved, e.g. after the department's core courses
     * were bulk-allocated), since it only ever adds the one course; the
     * list's own status is left as it is. Does nothing, and reports it, if
     * the course is not actually an elective eligible to this student or is
     * already on their list.
     */
    public function addApprovedElective(Course $course, User $approver): bool
    {
        if (! $course->is_elective || $this->resultsCompiled()) {
            return false;
        }

        if (! $this->eligibleCourses()->whereKey($course->id)->exists()) {
            return false;
        }

        $this->createRegistration($course, 'allocated', 'approved', $approver);

        return true;
    }

    /**
     * An Admin or Exam Officer takes a student off one elective, whoever
     * added it and whatever its status - the counterpart to
     * addApprovedElective(), for when the student changes their mind.
     * Core courses are never removed this way; they follow the department,
     * not a staff pick. Nor is an elective that already has marks, since
     * they would be deleted with it.
     */
    public function removeApprovedElective(CourseRegistration $registration): bool
    {
        if ($registration->student_id !== $this->student_id || $registration->academic_session_id !== $this->academic_session_id) {
            return false;
        }

        if (! $registration->course->is_elective) {
            return false;
        }

        if ($registration->hasRecordedMarks() || $this->resultsCompiled()) {
            return false;
        }

        $registration->delete();

        return true;
    }

    /**
     * Only courses the student added themselves can be removed; allocated
     * core courses stay.
     */
    public function removeCourse(CourseRegistration $registration): void
    {
        $this->ensureEditable();
        $this->ensureResultsNotCompiled();

        if ($registration->source !== 'self') {
            throw new DomainException('Core courses allocated by your department cannot be removed.');
        }

        if ($registration->status === 'approved') {
            throw new DomainException('This course has already been approved and cannot be removed.');
        }

        $registration->delete();
    }

    public function submit(): void
    {
        $this->ensureEditable();

        if (! $this->registrations()->exists()) {
            throw new DomainException('Add at least one course before submitting.');
        }

        $this->update([
            'status' => self::SUBMITTED,
            'submitted_at' => now(),
            'reviewed_by' => null,
            'reviewed_at' => null,
            'rejection_reason' => null,
        ]);
    }

    public function approve(User $reviewer): void
    {
        $this->ensureSubmitted();

        DB::transaction(function () use ($reviewer): void {
            $this->registrations()->update([
                'status' => 'approved',
                'approved_by' => $reviewer->id,
                'approved_at' => now(),
            ]);

            $this->update([
                'status' => self::APPROVED,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);
        });
    }

    public function reject(User $reviewer, string $reason): void
    {
        $this->ensureSubmitted();

        $this->update([
            'status' => self::REJECTED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ]);
    }

    protected function createRegistration(Course $course, string $source, string $status = 'pending', ?User $approver = null): CourseRegistration
    {
        $student = $this->student;
        $ranks = $this->levelRanks();

        return CourseRegistration::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_session_id' => $this->academic_session_id,
            'status' => $status,
            'source' => $source,
            'approved_by' => $approver?->id,
            'approved_at' => $status === 'approved' ? now() : null,
            'student_level_code' => $student->level,
            'course_level_code' => $course->level_code,
            'is_carryover' => isset($ranks[$course->level_code], $ranks[$student->level]) && $ranks[$course->level_code] < $ranks[$student->level],
        ]);
    }

    /**
     * Level codes the student's programme uses, mapped to their order, so
     * "lower level" is decided by the school's own sort order and a Degree
     * level is never compared with a Diploma one. When the student's own
     * level is not among them (its type is unset or differs from their
     * department's), only that level is offered and nothing is a carryover.
     *
     * @return array<string, int>
     */
    protected function levelRanks(): array
    {
        $student = $this->student;

        if (blank($student->level)) {
            return [];
        }

        $ranks = Level::ranksForProgramme(
            $student->school_id,
            Department::query()->whereKey($student->department_id)->value('programme_type'),
        );

        return array_key_exists($student->level, $ranks) ? $ranks : [$student->level => 0];
    }

    /**
     * Semester-specific courses only match a session of the same semester;
     * courses or sessions without a semester are not filtered.
     */
    protected function limitToSessionSemester(Builder $query): void
    {
        $semester = $this->academicSession->semester;

        if ($semester !== null) {
            $query->where(fn (Builder $query) => $query->whereNull('semester')->orWhere('semester', $semester));
        }
    }

    /**
     * The student's results for this session are compiled (and not
     * reopened): their course list stays as the results were worked out.
     */
    public function resultsCompiled(): bool
    {
        return SemesterResult::lockedFor($this->student_id, $this->academic_session_id);
    }

    protected function ensureResultsNotCompiled(): void
    {
        if ($this->resultsCompiled()) {
            throw new DomainException(ResultCompilation::LOCKED_MESSAGE);
        }
    }

    protected function ensureEditable(): void
    {
        if (! $this->isEditable()) {
            throw new DomainException('This course list has been submitted and can no longer be changed.');
        }
    }

    /**
     * Looser than ensureEditable(): also allows an already-approved list
     * (the Admin's allocate-and-approve action may revisit it), but still
     * refuses one submitted and awaiting the Admin's own review.
     */
    protected function ensureNotAwaitingReview(): void
    {
        if ($this->status === self::SUBMITTED) {
            throw new DomainException('This course list is submitted and awaiting review.');
        }
    }

    protected function ensureSubmitted(): void
    {
        if ($this->status !== self::SUBMITTED) {
            throw new DomainException('Only a submitted course list can be reviewed.');
        }
    }
}
