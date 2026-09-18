<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Database\Seeders\AcademicSessionSeeder;
use Database\Seeders\CourseSeeder;
use Database\Seeders\LecturerSeeder;
use Database\Seeders\LevelSeeder;
use Illuminate\Support\Facades\DB;

function lecturerSeedingSetup(): array
{
    $schools = School::factory()->count(2)->create();

    foreach ($schools as $school) {
        $science = Faculty::factory()->create(['school_id' => $school->id, 'name' => 'Faculty of Science']);
        Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $science->id, 'name' => 'Computer Science', 'code' => 'CSC']);
        Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $science->id, 'name' => 'Physics', 'code' => 'PHY']);
        LevelSeeder::seedSchool($school);
    }

    test()->seed([AcademicSessionSeeder::class, CourseSeeder::class]);

    return [$schools[0], $schools[1]];
}

it('gives every department two lecturers and every course a lecturer of the right school', function () {
    [$school, $other] = lecturerSeedingSetup();
    $this->seed(LecturerSeeder::class);

    foreach (Department::all() as $department) {
        $lecturers = User::where('department_id', $department->id)->whereHas('roles', fn ($r) => $r->where('name', 'Lecturer'))->get();

        expect($lecturers)->toHaveCount(2)
            ->and($lecturers->every(fn (User $u) => $u->school_id === $department->school_id))->toBeTrue();
    }

    foreach ([$school, $other] as $s) {
        Course::where('school_id', $s->id)->each(function (Course $course) use ($s): void {
            $lecturers = $course->lecturers()->get();

            expect($lecturers->count())->toBeGreaterThanOrEqual(1)
                ->and($lecturers->every(fn (User $u) => $u->school_id === $s->id))->toBeTrue();
        });
    }
});

it('assigns department courses to that department\'s lecturers, and shared electives to eligible departments', function () {
    [$school] = lecturerSeedingSetup();
    $this->seed(LecturerSeeder::class);

    $csc = Department::where('school_id', $school->id)->where('code', 'CSC')->first();

    Course::where('department_id', $csc->id)->each(function (Course $course) use ($csc): void {
        expect($course->lecturers()->pluck('users.department_id')->unique()->all())->toBe([$csc->id]);
    });

    Course::facultyElectives()->where('school_id', $school->id)->each(function (Course $course): void {
        $eligible = $course->eligibleDepartments()->pluck('departments.id')->all();

        expect($course->lecturers->every(fn (User $u) => in_array($u->department_id, $eligible, true)))->toBeTrue();
    });

    Course::schoolElectives()->where('school_id', $school->id)->each(fn (Course $course) => expect($course->lecturers)->toHaveCount(2));
});

it('spreads a department\'s courses across its lecturers', function () {
    [$school] = lecturerSeedingSetup();
    $this->seed(LecturerSeeder::class);

    $csc = Department::where('school_id', $school->id)->where('code', 'CSC')->first();
    $load = DB::table('course_user')
        ->join('courses', 'courses.id', '=', 'course_user.course_id')
        ->where('courses.department_id', $csc->id)
        ->selectRaw('user_id, count(*) as total')
        ->groupBy('user_id')
        ->pluck('total');

    expect($load)->toHaveCount(2)->and($load->min())->toBeGreaterThanOrEqual(8);
});

it('is safe to re-run and never overrides existing assignments', function () {
    [$school] = lecturerSeedingSetup();
    $this->seed(LecturerSeeder::class);

    $session = AcademicSession::currentFor($school->id);
    $course = Course::where('school_id', $school->id)->where('code', 'CSC101')->first();
    $chosen = User::factory()->staff()->create(['school_id' => $school->id, 'department_id' => Department::where('school_id', $school->id)->first()->id]);
    $chosen->roles()->attach(Role::firstWhere('name', 'Lecturer'));
    $course->assignLecturers([$chosen->id]);

    $assignments = DB::table('course_user')->count();
    $lecturers = User::whereHas('roles', fn ($r) => $r->where('name', 'Lecturer'))->count();

    $this->seed(LecturerSeeder::class);

    expect(DB::table('course_user')->count())->toBe($assignments)
        ->and(User::whereHas('roles', fn ($r) => $r->where('name', 'Lecturer'))->count())->toBe($lecturers)
        ->and($course->lecturersForSession($session)->pluck('users.id')->all())->toBe([$chosen->id]);
});

it('creates lecturers but assigns nothing for a school without a current session', function () {
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id, 'name' => 'History', 'code' => 'HIS']);
    $this->seed(CourseSeeder::class);

    $this->seed(LecturerSeeder::class);

    expect(User::where('school_id', $school->id)->count())->toBe(2)
        ->and(DB::table('course_user')->count())->toBe(0);
});
