<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Actions\Results\Engine\Totals;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceChange;
use App\Models\OpeningBalanceFailedCourse;
use App\Models\SemesterResult;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Every change to one student's opening balance after it was imported, each
 * checked the way the import checks it and recorded with old and new values:
 * linking or unlinking an outstanding course, reviewing a CGPA difference,
 * editing the figures, adding or removing an outstanding course, deleting.
 * Changing figures or courses needs a reason and is refused once the balance
 * is locked (its correction comes with compiling, in a later release).
 * Linking stays possible after the lock.
 *
 * Every change restates the cumulative figures of the student's compiled
 * semesters (restatesCount() says how many, for a preview).
 */
class ManageOpeningBalance
{
    public const LOCKED_MESSAGE = 'This opening balance is locked: the student\'s first Lumix semester has been finalized. It can only be corrected through the results, with a preview of what changes.';

    public function __construct(
        private readonly ResolveResultPolicy $policies,
        private readonly MatchOpeningBalanceCourse $matcher,
        private readonly RestateCumulativeResults $restate,
    ) {}

    /**
     * How many compiled semester results a change to this balance restates
     * (every one of the student's), for showing before the change.
     */
    public function restatesCount(OpeningBalance $balance): int
    {
        return SemesterResult::query()->where('student_id', $balance->student_id)->count();
    }

    /**
     * Points an outstanding course at the Lumix course it is, so passing that
     * course later counts as the repeat. Any course of the student's school
     * and programme can be chosen, not only the candidates offered.
     *
     * @throws DomainException when the course can't be linked
     */
    public function link(OpeningBalanceFailedCourse $failed, int $courseId, User $user, ?string $reason = null): void
    {
        $balance = $failed->openingBalance;
        $course = Course::query()->where('school_id', $balance->school_id)->find($courseId);

        if ($course === null) {
            throw new DomainException('Choose a course of this school.');
        }

        if ($course->programme_type !== $balance->student->department?->programme_type) {
            throw new DomainException("{$course->code} is not a course of the student's programme.");
        }

        $this->change($balance, 'linked', $reason, $user, function () use ($failed, $course, $user): void {
            $failed->update(['course_id' => $course->id, 'match_status' => OpeningBalanceFailedCourse::LINKED, 'linked_by' => $user->id, 'linked_at' => now()]);
        });
    }

    /**
     * Undoes a link (or an automatic match) that was wrong.
     *
     * @throws DomainException without a reason
     */
    public function unlink(OpeningBalanceFailedCourse $failed, string $reason, User $user): void
    {
        $this->needReason($reason);

        $this->change($failed->openingBalance, 'linked', $reason, $user, function () use ($failed, $user): void {
            $failed->update(['course_id' => null, 'match_status' => OpeningBalanceFailedCourse::UNLINKED, 'linked_by' => $user->id, 'linked_at' => now()]);
        });
    }

    /**
     * Someone has looked at why the school's CGPA differs from CTGP ÷ CTCR;
     * the student's results can then be compiled.
     *
     * @throws DomainException without a note, or when there is nothing to review
     */
    public function reviewMismatch(OpeningBalance $balance, string $note, User $user): void
    {
        if ($balance->cgpa_matches !== false) {
            throw new DomainException('The school\'s CGPA matches CTGP ÷ CTCR, so there is nothing to review.');
        }

        if (trim($note) === '') {
            throw new DomainException('Say what you found, e.g. "School rounded down; our figure is right".');
        }

        $this->change($balance, 'reviewed', $note, $user, function () use ($balance, $note, $user): void {
            $balance->update(['mismatch_reviewed_by' => $user->id, 'mismatch_reviewed_at' => now(), 'mismatch_note' => trim($note)]);
        });
    }

    /**
     * New figures (CTCR, CTCE, CTGP, and the school's CGPA, which may be
     * blank). The CGPA check is redone; a new difference needs a new review.
     *
     * @param  array{ctcr: mixed, ctce: mixed, ctgp: mixed, issued_cgpa?: mixed}  $data
     *
     * @throws DomainException saying what is wrong
     */
    public function edit(OpeningBalance $balance, array $data, string $reason, User $user): void
    {
        $this->needUnlocked($balance);
        $this->needReason($reason);
        $snapshot = $this->policy($balance);

        $ctcr = $this->whole($data['ctcr'], 'CTCR');
        $ctce = $this->whole($data['ctce'], 'CTCE');
        $ctgp = $this->point($data['ctgp'], 'CTGP');
        $issued = filled($data['issued_cgpa'] ?? null) ? $this->point($data['issued_cgpa'], 'CGPA') : null;
        $outstanding = (int) $balance->failedCourses()->sum('credit_units');

        $this->refuse(array_filter([
            $ctcr <= 0 ? 'CTCR must be more than 0.' : null,
            $ctce > $ctcr ? "CTCE ({$ctce}) can't be more than CTCR ({$ctcr})." : null,
            $ctgp > $ctcr * $snapshot->scale->maxGradePoint ? 'CTGP is more than CTCR × the maximum grade point ('.Scaled::format($ctcr * $snapshot->scale->maxGradePoint, Scaled::POINT).').' : null,
            $issued !== null && $issued > $snapshot->scale->maxGradePoint ? 'The CGPA can\'t be more than the maximum grade point.' : null,
            $outstanding > $ctcr - $ctce ? "The outstanding courses add up to {$outstanding} unit(s), more than CTCR − CTCE (".($ctcr - $ctce).'). Remove some first.' : null,
        ]));

        $computed = Totals::from($ctcr, $ctce, $ctgp, $snapshot->scale)->gpa;

        $this->change($balance, 'edited', $reason, $user, function () use ($balance, $ctcr, $ctce, $ctgp, $issued, $computed, $snapshot): void {
            $balance->update([
                'ctcr' => $ctcr,
                'ctce' => $ctce,
                'ctgp' => Scaled::format($ctgp, Scaled::POINT),
                'issued_cgpa' => $issued === null ? null : Scaled::format($issued, Scaled::POINT),
                'computed_cgpa' => $computed === null ? null : Scaled::format($computed, Scaled::POINT),
                'cgpa_matches' => $issued === null ? null : $issued === $computed,
                'result_policy_version_id' => $snapshot->versionId,
                'mismatch_reviewed_by' => null,
                'mismatch_reviewed_at' => null,
                'mismatch_note' => null,
            ]);
        });
    }

    /**
     * Another failed course the student still owes, matched to a Lumix course
     * the same way the import does.
     *
     * @throws DomainException saying what is wrong
     */
    public function addCourse(OpeningBalance $balance, string $code, mixed $units, mixed $gradePoint, string $reason, User $user): OpeningBalanceFailedCourse
    {
        $this->needUnlocked($balance);
        $this->needReason($reason);
        $snapshot = $this->policy($balance);
        $code = trim($code);
        $normalised = OpeningBalanceFailedCourse::normalise($code);
        $units = $this->whole($units, 'Credit units');
        $point = $this->point($gradePoint, 'Grade point');
        $outstanding = (int) $balance->failedCourses()->sum('credit_units') + $units;

        $this->refuse(array_filter([
            $code === '' ? 'Course code is required.' : null,
            $units < 1 || $units > 99 ? 'Credit units must be from 1 to 99.' : null,
            $point > $snapshot->scale->maxGradePoint ? 'Grade point can\'t be more than the maximum grade point.' : null,
            $balance->failedCourses()->where('normalised_code', $normalised)->exists() ? "{$code} is already listed." : null,
            $outstanding > $balance->ctcr - $balance->ctce ? "The outstanding courses would add up to {$outstanding} unit(s), more than CTCR − CTCE (".($balance->ctcr - $balance->ctce).').' : null,
        ]));

        $match = $this->matcher->match($normalised, $balance->student, $this->matcher->coursesByCode($balance->school_id));
        $failed = null;

        $this->change($balance, 'edited', $reason, $user, function () use ($balance, $code, $normalised, $units, $point, $match, &$failed): void {
            $failed = $balance->failedCourses()->create([
                'school_id' => $balance->school_id,
                'course_code' => $code,
                'normalised_code' => $normalised,
                'credit_units' => $units,
                'grade_point' => Scaled::format($point, Scaled::POINT),
                'course_id' => $match['course']?->id,
                'match_status' => $match['status'],
                'candidates' => $match['candidates'] === [] ? null : $match['candidates'],
            ]);
        });

        return $failed;
    }

    /**
     * @throws DomainException when locked or without a reason
     */
    public function removeCourse(OpeningBalanceFailedCourse $failed, string $reason, User $user): void
    {
        $this->needUnlocked($failed->openingBalance);
        $this->needReason($reason);

        $this->change($failed->openingBalance, 'edited', $reason, $user, fn () => $failed->delete());
    }

    /**
     * @throws DomainException when locked or without a reason
     */
    public function delete(OpeningBalance $balance, string $reason, User $user): void
    {
        $this->needUnlocked($balance);
        $this->needReason($reason);

        DB::transaction(function () use ($balance, $reason, $user): void {
            OpeningBalanceChange::create([
                'school_id' => $balance->school_id,
                'student_id' => $balance->student_id,
                'opening_balance_id' => null,
                'action' => 'deleted',
                'old_values' => $balance->historyValues(),
                'reason' => trim($reason),
                'changed_by' => $user->name,
                'user_id' => $user->id,
                'changed_at' => now(),
            ]);

            $balance->delete();
            $this->restate->forStudent($balance->student_id, null, 'opening_balance', $user, 'Opening balance deleted: '.trim($reason));
        });
    }

    /**
     * Makes the change and records it with the balance before and after.
     */
    protected function change(OpeningBalance $balance, string $action, ?string $reason, User $user, callable $change): void
    {
        DB::transaction(function () use ($balance, $action, $reason, $user, $change): void {
            OpeningBalance::query()->whereKey($balance->id)->lockForUpdate()->first();
            $old = $balance->historyValues();

            $change();

            OpeningBalanceChange::create([
                'school_id' => $balance->school_id,
                'student_id' => $balance->student_id,
                'opening_balance_id' => $balance->id,
                'action' => $action,
                'old_values' => $old,
                'new_values' => $balance->refresh()->historyValues(),
                'reason' => filled($reason) ? trim((string) $reason) : null,
                'changed_by' => $user->name,
                'user_id' => $user->id,
                'changed_at' => now(),
            ]);

            // compiled semesters start from this balance: their cumulative figures follow
            $this->restate->forStudent($balance->student_id, null, 'opening_balance', $user, OpeningBalanceChange::ACTIONS[$action].(filled($reason) ? ': '.trim((string) $reason) : ''));
        });
    }

    /**
     * The rules the balance is checked with: those in force for the
     * student's programme in the current academic year, as at import.
     *
     * @throws DomainException when none are in force, or its grading scheme is not confirmed
     */
    protected function policy(OpeningBalance $balance): PolicySnapshot
    {
        $year = AcademicSession::currentFor($balance->school_id)?->academic_year;
        $version = $year === null ? null : $this->policies->version($balance->school_id, $balance->student->department?->programme_type, $year);

        if ($version === null) {
            throw new DomainException('No result policy is in force for the student\'s programme in the current academic year, so the balance can\'t be checked.');
        }

        if (! $version->gradingScheme->isConfirmed()) {
            throw new DomainException("The grading scheme \"{$version->gradingScheme->name}\" was changed and hasn't been confirmed again, so the balance can't be checked. Confirm it first.");
        }

        return $this->policies->freeze($version);
    }

    protected function whole(mixed $value, string $label): int
    {
        if (! preg_match('/^\d+$/', trim((string) $value))) {
            throw new DomainException("{$label} must be a whole number.");
        }

        return (int) $value;
    }

    protected function point(mixed $value, string $label): int
    {
        try {
            return Scaled::parse((string) $value, Scaled::POINT);
        } catch (InvalidArgumentException) {
            throw new DomainException("{$label} must be a number of 0 or more with at most 2 decimals.");
        }
    }

    protected function needUnlocked(OpeningBalance $balance): void
    {
        if ($balance->isLocked()) {
            throw new DomainException(self::LOCKED_MESSAGE);
        }
    }

    protected function needReason(?string $reason): void
    {
        if (trim((string) $reason) === '') {
            throw new DomainException('Give a reason for this change.');
        }
    }

    /**
     * @param  array<int, string>  $problems
     */
    protected function refuse(array $problems): void
    {
        if ($problems !== []) {
            throw new DomainException(implode(' ', $problems));
        }
    }
}
