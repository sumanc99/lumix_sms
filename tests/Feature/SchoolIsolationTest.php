<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/*
| Lumix has no global "current school" scope: every Filament resource applies
| the signed-in user's school in getEloquentQuery() itself. These tests are the
| safety net for that convention - a NEW Admin- or Staff-panel resource that
| forgets to scope its query makes the first test fail, and real rows of a
| second school are checked never to appear in the second.
*/

/**
 * @return array{school: School, faculty: Faculty, department: Department, student: Student, staff: User}
 */
function isolatedSchool(): array
{
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);
    $level = Level::factory()->create(['school_id' => $school->id]);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => $level->code]);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => $level->code]);
    CourseRegistrationSubmission::factory()->create(['student_id' => $student->id, 'academic_session_id' => $session->id, 'status' => CourseRegistrationSubmission::SUBMITTED]);

    $staff = User::factory()->staff()->create(['school_id' => $school->id, 'department_id' => $department->id]);
    $staff->roles()->attach(Role::firstOrCreate(['name' => 'Lecturer']));
    $course->assignLecturers([$staff->id]);

    return compact('school', 'faculty', 'department', 'student', 'staff');
}

function signedInAs(string $role, School $school, ?Department $department = null): User
{
    $user = User::factory()->staff()->create(['school_id' => $school->id, 'department_id' => $department?->id]);
    $user->roles()->attach(Role::firstOrCreate(['name' => $role]));

    return $user;
}

function schoolOf(Model $row): ?int
{
    return $row->school_id ?? $row->student?->school_id ?? $row->course?->school_id;
}

it('binds every Admin- and Staff-panel resource query to the signed-in user\'s school', function (string $panel, string $role, bool $needsDepartment) {
    $this->seed(RolePermissionSeeder::class);
    $mine = isolatedSchool();
    isolatedSchool();

    $user = signedInAs($role, $mine['school'], $needsDepartment ? $mine['department'] : null);
    $this->actingAs($user);
    Filament::setCurrentPanel($panel);

    $resources = Filament::getPanel($panel)->getResources();

    expect($resources)->not->toBeEmpty();

    foreach ($resources as $resource) {
        expect(in_array($mine['school']->id, $resource::getEloquentQuery()->getBindings(), true))
            ->toBeTrue("{$resource} does not scope its query to the signed-in user's school");
    }
})->with([
    'Admin panel as School Admin' => ['admin', 'Admin', false],
    'Staff panel as Exam Officer' => ['staff', 'Exam Officer', false],
    'Staff panel as HOD' => ['staff', 'HOD', true],
    'Staff panel as Lecturer' => ['staff', 'Lecturer', true],
]);

it('never returns another school\'s rows from an Admin- or Staff-panel resource', function (string $panel, string $role, bool $needsDepartment) {
    $this->seed(RolePermissionSeeder::class);
    $mine = isolatedSchool();
    $other = isolatedSchool();

    $user = signedInAs($role, $mine['school'], $needsDepartment ? $mine['department'] : null);
    $this->actingAs($user);
    Filament::setCurrentPanel($panel);

    $rowsSeen = 0;

    foreach (Filament::getPanel($panel)->getResources() as $resource) {
        foreach ($resource::getEloquentQuery()->get() as $row) {
            $rowsSeen++;

            expect(schoolOf($row))->toBe($mine['school']->id, "{$resource} returned a row of another school");
        }
    }

    expect($rowsSeen)->toBeGreaterThan(0);
})->with([
    'Admin panel as School Admin' => ['admin', 'Admin', false],
    'Staff panel as Exam Officer' => ['staff', 'Exam Officer', false],
    'Staff panel as HOD' => ['staff', 'HOD', true],
    'Staff panel as Lecturer' => ['staff', 'Lecturer', true],
]);
