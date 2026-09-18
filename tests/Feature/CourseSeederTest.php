<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use Database\Seeders\CourseSeeder;
use Database\Seeders\LevelSeeder;

function seededStructure(): array
{
    $schools = School::factory()->count(2)->create();

    foreach ($schools as $school) {
        $science = Faculty::factory()->create(['school_id' => $school->id, 'name' => 'Faculty of Science']);
        $arts = Faculty::factory()->create(['school_id' => $school->id, 'name' => 'Faculty of Arts']);
        Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $science->id, 'name' => 'Computer Science', 'code' => 'CSC']);
        Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $science->id, 'name' => 'Physics', 'code' => 'PHY']);
        Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $arts->id, 'name' => 'History', 'code' => 'HIS']);
    }

    LevelSeeder::seedSchool($schools[0]);
    LevelSeeder::seedSchool($schools[1]);

    return [$schools[0], $schools[1]];
}

it('gives every department its own courses across levels 100 to 400', function () {
    [$school] = seededStructure();
    $this->seed(CourseSeeder::class);

    $csc = Department::where('school_id', $school->id)->where('code', 'CSC')->first();
    $courses = Course::departmentCourses()->where('department_id', $csc->id)->get();

    expect($courses)->toHaveCount(16)
        ->and($courses->pluck('level_code')->unique()->sort()->values()->all())->toBe(['100L', '200L', '300L', '400L'])
        ->and($courses->pluck('code')->all())->toContain('CSC101', 'CSC204', 'CSC401')
        ->and($courses->firstWhere('code', 'CSC201')->title)->toBe('Data Structures and Algorithms')
        ->and($courses->every(fn (Course $c) => $c->school_id === $school->id && $c->faculty_id === $csc->faculty_id && ! $c->is_elective))->toBeTrue()
        ->and($courses->where('semester', 'first'))->toHaveCount(8);
});

it('creates faculty electives once, shared by that faculty\'s departments only', function () {
    [$school] = seededStructure();
    $this->seed(CourseSeeder::class);

    $science = Faculty::where('school_id', $school->id)->where('name', 'Faculty of Science')->first();
    $shared = Course::facultyElectives()->where('school_id', $school->id)->where('faculty_id', $science->id)->get();
    $scienceDepartments = Department::where('faculty_id', $science->id)->pluck('id')->all();

    expect($shared->count())->toBeBetween(1, 3)
        ->and($shared->every(fn (Course $c) => $c->department_id === null && $c->is_elective))->toBeTrue()
        ->and($shared->pluck('code')->unique())->toHaveCount($shared->count());

    foreach ($shared as $course) {
        expect($course->eligibleDepartments()->pluck('departments.id')->all())->toEqualCanonicalizing($scienceDepartments);
    }
});

it('creates two school-wide electives per school, open to every department', function () {
    [$school, $other] = seededStructure();
    $this->seed(CourseSeeder::class);

    foreach ([$school, $other] as $s) {
        $open = Course::schoolElectives()->where('school_id', $s->id)->get();

        expect($open)->toHaveCount(2)
            ->and($open->every(fn (Course $c) => $c->faculty_id === null && $c->department_id === null && $c->is_elective))->toBeTrue()
            ->and($open->every(fn (Course $c) => $c->eligibleDepartments()->doesntExist()))->toBeTrue();
    }
});

it('keeps each school\'s courses separate and can be re-run without duplicates or overwriting', function () {
    [$school, $other] = seededStructure();
    $this->seed(CourseSeeder::class);

    $schoolCount = Course::where('school_id', $school->id)->count();
    Course::where('school_id', $school->id)->where('code', 'CSC101')->update(['title' => 'Hand-edited title']);

    $this->seed(CourseSeeder::class);

    expect(Course::where('school_id', $school->id)->count())->toBe($schoolCount)
        ->and(Course::where('school_id', $other->id)->count())->toBe($schoolCount)
        ->and(Course::where('school_id', $school->id)->where('code', 'CSC101')->value('title'))->toBe('Hand-edited title')
        ->and(Course::where('school_id', $school->id)->whereIn('department_id', Department::where('school_id', $other->id)->pluck('id'))->exists())->toBeFalse();
});

it('falls back to generic courses for a department it does not know', function () {
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id, 'name' => 'Faculty of Health']);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id, 'name' => 'nursing science', 'code' => null]);

    $this->seed(CourseSeeder::class);

    $courses = Course::where('department_id', $department->id)->get();

    expect($courses)->toHaveCount(16)
        ->and($courses->pluck('code')->all())->toContain('NUR101')
        ->and($courses->firstWhere('code', 'NUR101')->title)->toBe('Introduction to Nursing Science')
        ->and(Course::facultyElectives()->where('faculty_id', $faculty->id)->count())->toBe(2);
});
