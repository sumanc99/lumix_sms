<?php

use App\Actions\ChangeLevelProgrammeType;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Level;
use App\Models\LevelProgrammeTypeChange;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\LevelSeeder;

/**
 * Degree 100L-300L, then Diploma D1-D2 sorted after them, as on the client's
 * ladder - so by sort order alone every Degree level looks "lower" than D1.
 *
 * @return array{school: School, degree: Department, diploma: Department, session: AcademicSession}
 */
function programmeLadder(): array
{
    $school = School::factory()->create();

    foreach ([['100L', 'degree'], ['200L', 'degree'], ['300L', 'degree'], ['D1', 'diploma'], ['D2', 'diploma']] as $position => [$code, $type]) {
        Level::create(['school_id' => $school->id, 'code' => $code, 'name' => $code, 'programme_type' => $type, 'sort_order' => ($position + 1) * 100]);
    }

    return [
        'school' => $school,
        'degree' => Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree']),
        'diploma' => Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'diploma']),
        'session' => AcademicSession::factory()->current()->create(['school_id' => $school->id, 'semester' => null]),
    ];
}

function ladderLevel(School $school, string $code): Level
{
    return Level::query()->where('school_id', $school->id)->where('code', $code)->sole();
}

function levelAdmin(School $school): User
{
    return User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin, 'name' => 'Registry Admin']);
}

it('records who set an empty programme type from the admin screens', function () {
    $school = School::factory()->create();
    $level = Level::create(['school_id' => $school->id, 'code' => 'D3', 'name' => 'D3', 'sort_order' => 3]);
    $admin = levelAdmin($school);

    app(ChangeLevelProgrammeType::class)->handle($level, 'diploma', $admin);

    $change = LevelProgrammeTypeChange::query()->sole();

    expect($level->fresh()->programme_type)->toBe('diploma')
        ->and($change->source)->toBe(LevelProgrammeTypeChange::SOURCE_ADMIN)
        ->and($change->user_id)->toBe($admin->id)
        ->and($change->changed_by)->toBe('Registry Admin')
        ->and($change->old_programme_type)->toBeNull()
        ->and($change->new_programme_type)->toBe('diploma');
});

it('lets the type of an unused level be changed, and records it', function () {
    ['school' => $school] = programmeLadder();

    app(ChangeLevelProgrammeType::class)->handle(ladderLevel($school, 'D2'), 'degree', levelAdmin($school));

    expect(ladderLevel($school, 'D2')->programme_type)->toBe('degree')
        ->and(LevelProgrammeTypeChange::query()->sole()->old_programme_type)->toBe('diploma');
});

it('refuses to change the type of a level in use', function (Closure $use) {
    $ladder = programmeLadder();
    $use($ladder);
    $level = ladderLevel($ladder['school'], 'D1');

    expect($level->isInUse())->toBeTrue()
        ->and(fn () => app(ChangeLevelProgrammeType::class)->handle($level, 'degree', levelAdmin($ladder['school'])))
        ->toThrow(DomainException::class, Level::PROGRAMME_TYPE_IN_USE_MESSAGE)
        ->and(ladderLevel($ladder['school'], 'D1')->programme_type)->toBe('diploma')
        ->and(LevelProgrammeTypeChange::count())->toBe(0);
})->with([
    'by a student' => [fn (array $ladder) => Student::factory()->create(['school_id' => $ladder['school']->id, 'department_id' => $ladder['diploma']->id, 'level' => 'D1'])],
    'by a course' => [fn (array $ladder) => Course::factory()->create(['school_id' => $ladder['school']->id, 'department_id' => $ladder['diploma']->id, 'level_code' => 'D1'])],
    // the student has since moved on, so only the registration still uses D1
    'by a registration' => [fn (array $ladder) => CourseRegistration::factory()->create([
        'student_id' => Student::factory()->create(['school_id' => $ladder['school']->id, 'department_id' => $ladder['diploma']->id, 'level' => 'D2'])->id,
        'course_id' => Course::factory()->create(['school_id' => $ladder['school']->id, 'department_id' => $ladder['diploma']->id, 'level_code' => 'D2'])->id,
        'academic_session_id' => $ladder['session']->id,
        'student_level_code' => 'D1',
    ])],
]);

it('refuses an unknown programme type', function () {
    ['school' => $school] = programmeLadder();

    expect(fn () => app(ChangeLevelProgrammeType::class)->handle(ladderLevel($school, 'D1'), 'hnd', levelAdmin($school)))
        ->toThrow(InvalidArgumentException::class);
});

it('never offers a level of the other programme as a carryover', function () {
    ['school' => $school, 'diploma' => $diploma, 'session' => $session] = programmeLadder();
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $diploma->id, 'level' => 'D2']);
    $course = fn (string $level) => Course::factory()->create(['school_id' => $school->id, 'department_id' => $diploma->id, 'level_code' => $level]);

    $own = $course('D2');
    $carryover = $course('D1');
    $course('200L'); // a diploma course filed under a Degree level sorted below D2

    $submission = CourseRegistrationSubmission::forStudent($student, $session);

    expect($submission->eligibleCourses()->pluck('id')->all())->toEqualCanonicalizing([$own->id, $carryover->id])
        ->and($submission->addCourse($carryover)->is_carryover)->toBeTrue()
        ->and($submission->addCourse($own)->is_carryover)->toBeFalse();
});

it('offers only the student\'s own level when that level has no type or the other programme\'s', function (string $studentLevel, ?string $levelType) {
    ['school' => $school, 'degree' => $degree, 'session' => $session] = programmeLadder();
    ladderLevel($school, '200L')->update(['programme_type' => $levelType]);
    Level::create(['school_id' => $school->id, 'code' => 'X1', 'name' => 'X1', 'sort_order' => 900]);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $degree->id, 'level' => $studentLevel]);
    $course = fn (string $level) => Course::factory()->create(['school_id' => $school->id, 'department_id' => $degree->id, 'level_code' => $level]);

    $own = $course($studentLevel);
    $course('100L');

    $submission = CourseRegistrationSubmission::forStudent($student, $session);

    expect($submission->eligibleCourses()->pluck('id')->all())->toBe([$own->id])
        ->and($submission->addCourse($own)->is_carryover)->toBeFalse();
})->with([
    'level without a type' => ['X1', null],
    'level of the other programme' => ['200L', 'diploma'],
]);

it('flags students and courses whose level belongs to the other programme', function () {
    ['school' => $school, 'degree' => $degree, 'diploma' => $diploma] = programmeLadder();
    Level::create(['school_id' => $school->id, 'code' => 'X1', 'name' => 'X1', 'sort_order' => 900]);
    $student = fn (Department $department, string $level) => Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => $level]);
    $course = fn (Department $department, string $level) => Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => $level]);

    $mismatchedStudent = $student($diploma, '100L');
    $student($degree, '100L');
    $student($diploma, 'X1'); // no type on the level: not a mismatch

    $mismatchedCourse = $course($degree, 'D1');
    $course($diploma, 'D1');
    $course($degree, 'X1');

    $students = Student::query()->where('school_id', $school->id)->withProgrammeTypes()->get();
    $courses = Course::query()->where('school_id', $school->id)->withLevelProgrammeType()->get();

    expect(Student::query()->withProgrammeMismatch()->pluck('id')->all())->toBe([$mismatchedStudent->id])
        ->and(Course::query()->withProgrammeMismatch()->pluck('id')->all())->toBe([$mismatchedCourse->id])
        ->and($students->filter->hasProgrammeMismatch()->values()->modelKeys())->toBe([$mismatchedStudent->id])
        ->and($courses->filter->hasProgrammeMismatch()->values()->modelKeys())->toBe([$mismatchedCourse->id])
        ->and($mismatchedStudent->fresh()->hasProgrammeMismatch())->toBeTrue();
});

it('does not overwrite a level\'s programme type when the default levels are seeded again', function () {
    $school = School::factory()->create();
    Level::create(['school_id' => $school->id, 'code' => '100L', 'name' => 'Old name', 'programme_type' => 'diploma', 'sort_order' => 1]);

    LevelSeeder::seedSchool($school);

    expect(ladderLevel($school, '100L')->only(['name', 'programme_type']))->toBe(['name' => '100 Level', 'programme_type' => 'diploma'])
        ->and(ladderLevel($school, '200L')->programme_type)->toBe('degree');
});
