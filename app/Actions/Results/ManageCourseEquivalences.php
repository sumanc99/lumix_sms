<?php

namespace App\Actions\Results;

use App\Models\Course;
use App\Models\CourseEquivalenceChange;
use App\Models\CourseEquivalenceGroup;
use App\Models\CourseResult;
use App\Models\Department;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Every change to course equivalence groups: create, add or remove a course,
 * rename, delete. Each needs a reason and is recorded. A group's courses are
 * all of its school and programme, a course is in at most one group, and a
 * group always has at least two courses (remove the last but one by deleting
 * the group instead).
 *
 * A change alters which attempts count as repeats, so compiled results of
 * the courses involved get their repeat key again and the students who took
 * them have their cumulative figures restated.
 */
class ManageCourseEquivalences
{
    public function __construct(private readonly RestateCumulativeResults $restate) {}

    /**
     * @param  array<int, int|string>  $courseIds
     *
     * @throws DomainException saying what is wrong
     */
    public function create(int $schoolId, string $name, string $programmeType, array $courseIds, string $reason, User $user): CourseEquivalenceGroup
    {
        $name = trim($name);
        $courseIds = array_values(array_unique(array_map('intval', $courseIds)));

        $problems = [
            ...$this->nameProblems($schoolId, $name, null),
            ...(array_key_exists($programmeType, Department::PROGRAMME_TYPES) ? [] : ['Choose Degree or Diploma.']),
            ...(count($courseIds) < 2 ? ['A group needs at least two courses.'] : []),
            ...$this->courseProblems($schoolId, $programmeType, $courseIds, null),
            ...$this->reasonProblems($reason),
        ];

        $this->refuse($problems);

        return DB::transaction(function () use ($schoolId, $name, $programmeType, $courseIds, $reason, $user): CourseEquivalenceGroup {
            $group = CourseEquivalenceGroup::create([
                'school_id' => $schoolId,
                'programme_type' => $programmeType,
                'name' => $name,
                'reason' => trim($reason),
                'created_by' => $user->id,
            ]);

            $this->record($group, 'created', null, null, $reason, $user);

            foreach ($courseIds as $courseId) {
                $this->attach($group, $courseId, $reason, $user);
            }

            $this->followCompiledResults($courseIds, $user, "Grouped as \"{$group->name}\": ".trim($reason));

            return $group->load('courses');
        });
    }

    /**
     * @throws DomainException saying what is wrong
     */
    public function add(CourseEquivalenceGroup $group, int $courseId, string $reason, User $user): void
    {
        $this->refuse([
            ...$this->courseProblems($group->school_id, $group->programme_type, [$courseId], $group->id),
            ...$this->reasonProblems($reason),
        ]);

        DB::transaction(function () use ($group, $courseId, $reason, $user): void {
            $this->lock($group);

            if (! $group->courses()->whereKey($courseId)->exists()) {
                $this->attach($group, $courseId, $reason, $user);
                $this->followCompiledResults($group->courses()->pluck('courses.id')->all(), $user, "Added to \"{$group->name}\": ".trim($reason));
            }
        });
    }

    /**
     * @throws DomainException saying what is wrong
     */
    public function remove(CourseEquivalenceGroup $group, int $courseId, string $reason, User $user): void
    {
        $this->refuse($this->reasonProblems($reason));

        DB::transaction(function () use ($group, $courseId, $reason, $user): void {
            $this->lock($group);
            $course = $group->courses()->whereKey($courseId)->first();

            if ($course === null) {
                throw new DomainException('That course is not in this group.');
            }

            if ($group->courses()->count() <= 2) {
                throw new DomainException('A group needs at least two courses. Delete the group instead if these courses should no longer count as the same.');
            }

            $group->courses()->detach($courseId);
            $this->record($group, 'removed', $course, null, $reason, $user);
            $this->followCompiledResults([$courseId, ...$group->courses()->pluck('courses.id')->all()], $user, "Removed from \"{$group->name}\": ".trim($reason));
        });
    }

    /**
     * @throws DomainException saying what is wrong
     */
    public function rename(CourseEquivalenceGroup $group, string $name, string $reason, User $user): void
    {
        $name = trim($name);
        $this->refuse([...$this->nameProblems($group->school_id, $name, $group->id), ...$this->reasonProblems($reason)]);

        if ($name === $group->name) {
            return;
        }

        DB::transaction(function () use ($group, $name, $reason, $user): void {
            $old = $group->name;
            $group->update(['name' => $name]);
            $this->record($group, 'renamed', null, "was \"{$old}\"", $reason, $user);
        });
    }

    /**
     * Its courses go back to counting separately; the history is kept.
     *
     * @throws DomainException when no reason is given
     */
    public function delete(CourseEquivalenceGroup $group, string $reason, User $user): void
    {
        $this->refuse($this->reasonProblems($reason));

        DB::transaction(function () use ($group, $reason, $user): void {
            $this->lock($group);
            $codes = $group->courses()->pluck('code')->implode(', ');
            $courseIds = $group->courses()->pluck('courses.id')->all();
            $this->record($group, 'deleted', null, $codes, $reason, $user);
            $group->delete();
            $this->followCompiledResults($courseIds, $user, "Group \"{$group->name}\" deleted: ".trim($reason));
        });
    }

    /**
     * Compiled results of these courses keep their repeat key as it was when
     * compiled: set it again, then restate the students who took them.
     *
     * @param  array<int, int>  $courseIds
     */
    protected function followCompiledResults(array $courseIds, User $user, string $note): void
    {
        $students = [];

        foreach (Course::query()->whereKey($courseIds)->get() as $course) {
            $key = $course->repeatKey();
            CourseResult::query()->where('course_id', $course->id)->where('repeat_key', '!=', $key)->update(['repeat_key' => $key]);
            array_push($students, ...CourseResult::query()->where('course_id', $course->id)->pluck('student_id')->all());
        }

        foreach (array_unique($students) as $studentId) {
            $this->restate->forStudent($studentId, null, 'equivalence', $user, $note);
        }
    }

    protected function attach(CourseEquivalenceGroup $group, int $courseId, string $reason, User $user): void
    {
        $group->courses()->attach($courseId, ['school_id' => $group->school_id]);
        $this->record($group, 'added', Course::query()->find($courseId), null, $reason, $user);
    }

    protected function record(CourseEquivalenceGroup $group, string $action, ?Course $course, ?string $detail, string $reason, User $user): void
    {
        CourseEquivalenceChange::create([
            'school_id' => $group->school_id,
            'course_equivalence_group_id' => $group->id,
            'group_name' => $group->name,
            'action' => $action,
            'course_id' => $course?->id,
            'course_code' => $course?->code,
            'detail' => $detail,
            'reason' => trim($reason),
            'changed_by' => $user->name,
            'user_id' => $user->id,
            'changed_at' => now(),
        ]);

        Log::info('Course equivalence changed', ['school_id' => $group->school_id, 'group_id' => $group->id, 'action' => $action, 'course_id' => $course?->id, 'user_id' => $user->id]);
    }

    /**
     * @param  array<int, int>  $courseIds
     * @return array<int, string>
     */
    protected function courseProblems(int $schoolId, string $programmeType, array $courseIds, ?int $groupId): array
    {
        $courses = Course::query()->where('school_id', $schoolId)->whereKey($courseIds)->with('equivalenceGroups')->get()->keyBy('id');
        $problems = [];

        if (count($courseIds) !== $courses->count()) {
            $problems[] = 'Choose courses of this school.';
        }

        foreach ($courses as $course) {
            if ($course->programme_type !== $programmeType) {
                $problems[] = "{$course->code} is a ".(Department::PROGRAMME_TYPES[$course->programme_type] ?? 'no-programme').' course; a '.(Department::PROGRAMME_TYPES[$programmeType] ?? $programmeType).' group can only hold '.(Department::PROGRAMME_TYPES[$programmeType] ?? $programmeType).' courses.';
            }

            $other = $course->equivalenceGroups->first(fn (CourseEquivalenceGroup $group): bool => $group->id !== $groupId);

            if ($other !== null) {
                $problems[] = "{$course->code} is already in the group \"{$other->name}\"; a course can only be in one group.";
            }
        }

        return $problems;
    }

    /**
     * @return array<int, string>
     */
    protected function nameProblems(int $schoolId, string $name, ?int $groupId): array
    {
        if ($name === '') {
            return ['The group needs a name.'];
        }

        $taken = CourseEquivalenceGroup::query()->where('school_id', $schoolId)->where('name', $name)
            ->when($groupId !== null, fn ($query) => $query->whereKeyNot($groupId))
            ->exists();

        return $taken ? ["This school already has a group called \"{$name}\"."] : [];
    }

    /**
     * @return array<int, string>
     */
    protected function reasonProblems(string $reason): array
    {
        return trim($reason) === '' ? ['Give a reason for this change.'] : [];
    }

    /**
     * @param  array<int, string>  $problems
     *
     * @throws DomainException
     */
    protected function refuse(array $problems): void
    {
        if ($problems !== []) {
            throw new DomainException(implode(' ', $problems));
        }
    }

    protected function lock(CourseEquivalenceGroup $group): void
    {
        CourseEquivalenceGroup::query()->whereKey($group->id)->lockForUpdate()->first();
    }
}
