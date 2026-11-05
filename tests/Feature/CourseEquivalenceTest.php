<?php

use App\Actions\Results\ManageCourseEquivalences;
use App\Models\Course;
use App\Models\CourseEquivalenceChange;
use App\Models\CourseEquivalenceGroup;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\Gate;

/**
 * GST101 in three Degree departments, and one in a Diploma department.
 *
 * @return array{admin: User, csc: Course, acc: Course, eee: Course, slt: Course}
 */
function gstCourses(): array
{
    $school = School::factory()->create();
    $course = fn (string $code, string $programme) => Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => Department::factory()->create(['school_id' => $school->id, 'programme_type' => $programme])->id,
        'code' => $code,
    ]);

    return [
        'admin' => User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin, 'name' => 'Grace Admin']),
        'csc' => $course('GST101-CSC', 'degree'),
        'acc' => $course('GST101-ACC', 'degree'),
        'eee' => $course('GST101-EEE', 'degree'),
        'slt' => $course('GST101-SLT', 'diploma'),
    ];
}

function equivalences(): ManageCourseEquivalences
{
    return app(ManageCourseEquivalences::class);
}

it('groups courses so they count as the same course, and records why', function () {
    ['admin' => $admin, 'csc' => $csc, 'acc' => $acc, 'eee' => $eee] = gstCourses();

    $group = equivalences()->create($admin->school_id, 'Use of English', 'degree', [$csc->id, $acc->id], 'Same syllabus in every department', $admin);

    expect($group->courses->pluck('code')->all())->toBe(['GST101-ACC', 'GST101-CSC'])
        ->and($csc->repeatKey())->toBe("group:{$group->id}")
        ->and($acc->repeatKey())->toBe($csc->repeatKey())
        ->and($eee->repeatKey())->toBe("course:{$eee->id}")
        ->and(CourseEquivalenceChange::query()->orderBy('id')->get()->map->only(['action', 'course_code', 'reason', 'changed_by'])->all())->toBe([
            ['action' => 'created', 'course_code' => null, 'reason' => 'Same syllabus in every department', 'changed_by' => 'Grace Admin'],
            ['action' => 'added', 'course_code' => 'GST101-CSC', 'reason' => 'Same syllabus in every department', 'changed_by' => 'Grace Admin'],
            ['action' => 'added', 'course_code' => 'GST101-ACC', 'reason' => 'Same syllabus in every department', 'changed_by' => 'Grace Admin'],
        ]);
});

it('refuses a group of one programme holding the other\'s courses, fewer than two courses, or no reason', function () {
    ['admin' => $admin, 'csc' => $csc, 'slt' => $slt] = gstCourses();

    expect(fn () => equivalences()->create($admin->school_id, 'GST', 'degree', [$csc->id, $slt->id], 'x', $admin))
        ->toThrow(DomainException::class, 'GST101-SLT is a Diploma course; a Degree group can only hold Degree courses.')
        ->and(fn () => equivalences()->create($admin->school_id, 'GST', 'degree', [$csc->id], 'x', $admin))
        ->toThrow(DomainException::class, 'A group needs at least two courses.')
        ->and(fn () => equivalences()->create($admin->school_id, 'GST', 'degree', [$csc->id, $csc->id], ' ', $admin))
        ->toThrow(DomainException::class, 'A group needs at least two courses. Give a reason for this change.')
        ->and(CourseEquivalenceGroup::count())->toBe(0)
        ->and(CourseEquivalenceChange::count())->toBe(0);
});

it('keeps a course in one group only, and courses of another school out', function () {
    ['admin' => $admin, 'csc' => $csc, 'acc' => $acc, 'eee' => $eee] = gstCourses();
    $group = equivalences()->create($admin->school_id, 'Use of English', 'degree', [$csc->id, $acc->id], 'Same course', $admin);
    $foreign = gstCourses()['csc'];

    expect(fn () => equivalences()->create($admin->school_id, 'Another', 'degree', [$csc->id, $eee->id], 'x', $admin))
        ->toThrow(DomainException::class, 'GST101-CSC is already in the group "Use of English"')
        ->and(fn () => equivalences()->add($group, $foreign->id, 'x', $admin))
        ->toThrow(DomainException::class, 'Choose courses of this school.')
        ->and(fn () => equivalences()->create($admin->school_id, 'Use of English', 'degree', [$eee->id, $foreign->id], 'x', $admin))
        ->toThrow(DomainException::class, 'already has a group called "Use of English"');
});

it('adds and removes courses with a reason, but never leaves fewer than two', function () {
    ['admin' => $admin, 'csc' => $csc, 'acc' => $acc, 'eee' => $eee] = gstCourses();
    $group = equivalences()->create($admin->school_id, 'Use of English', 'degree', [$csc->id, $acc->id], 'Same course', $admin);

    equivalences()->add($group, $eee->id, 'EEE now teaches it too', $admin);
    equivalences()->remove($group, $acc->id, 'ACC changed its syllabus', $admin);

    expect($group->courses()->pluck('code')->all())->toBe(['GST101-CSC', 'GST101-EEE'])
        ->and($acc->repeatKey())->toBe("course:{$acc->id}")
        ->and($group->changes()->first()->only(['action', 'course_code', 'reason']))->toBe(['action' => 'removed', 'course_code' => 'GST101-ACC', 'reason' => 'ACC changed its syllabus'])
        ->and(fn () => equivalences()->remove($group, $csc->id, 'x', $admin))->toThrow(DomainException::class, 'Delete the group instead')
        ->and(fn () => equivalences()->add($group, $acc->id, '', $admin))->toThrow(DomainException::class, 'Give a reason');
});

it('deletes a group, keeping its history, so its courses count separately again', function () {
    ['admin' => $admin, 'csc' => $csc, 'acc' => $acc] = gstCourses();
    $group = equivalences()->create($admin->school_id, 'Use of English', 'degree', [$csc->id, $acc->id], 'Same course', $admin);

    equivalences()->rename($group, 'GST101 Use of English', 'Clearer name', $admin);
    equivalences()->delete($group, 'Merged by mistake', $admin);

    $history = CourseEquivalenceChange::query()->latest('id')->get();

    expect(CourseEquivalenceGroup::count())->toBe(0)
        ->and($csc->repeatKey())->toBe("course:{$csc->id}")
        ->and($history[0]->only(['action', 'group_name', 'detail', 'reason', 'course_equivalence_group_id']))
        ->toBe(['action' => 'deleted', 'group_name' => 'GST101 Use of English', 'detail' => 'GST101-ACC, GST101-CSC', 'reason' => 'Merged by mistake', 'course_equivalence_group_id' => null])
        ->and($history[1]->only(['action', 'detail']))->toBe(['action' => 'renamed', 'detail' => 'was "Use of English"']);
});

it('lets the Admin manage the school\'s groups and the Exam Officer only look at them', function () {
    ['admin' => $admin, 'csc' => $csc, 'acc' => $acc] = gstCourses();
    $group = equivalences()->create($admin->school_id, 'Use of English', 'degree', [$csc->id, $acc->id], 'Same course', $admin);
    $officer = User::factory()->create(['school_id' => $admin->school_id, 'role' => UserRole::ExamOfficer]);

    expect(Gate::forUser($admin)->allows('update', $group))->toBeTrue()
        ->and(Gate::forUser($officer)->allows('view', $group))->toBeTrue()
        ->and(Gate::forUser($officer)->allows('update', $group))->toBeFalse()
        ->and(Gate::forUser(User::factory()->create(['role' => UserRole::Admin]))->allows('view', $group))->toBeFalse();
});
