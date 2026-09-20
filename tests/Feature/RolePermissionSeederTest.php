<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Permission;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

function staffWithRole(string $role, School $school, ?Department $department = null): User
{
    $user = User::factory()->staff()->create(['school_id' => $school->id, 'department_id' => $department?->id]);
    $user->roles()->attach(Role::firstOrCreate(['name' => $role]));

    return $user;
}

it('gives each role the permissions its work needs, and adds without removing', function () {
    $this->seed(RolePermissionSeeder::class);
    Role::firstOrCreate(['name' => 'Lecturer'])->permissions()->attach(
        Permission::firstOrCreate(['name' => 'manage_schools'])->id,
    );

    $this->seed(RolePermissionSeeder::class); // safe to run again

    $grants = fn (string $role): array => Role::where('name', $role)->firstOrFail()->permissions()->pluck('name')->sort()->values()->all();

    expect($grants('Exam Officer'))->toBe(['manage_students', 'view_courses'])
        ->and($grants('HOD'))->toBe(['assign_courses', 'manage_students', 'view_courses'])
        ->and($grants('Admin'))->toBe(['assign_courses', 'view_courses'])
        ->and($grants('Lecturer'))->toBe(['manage_schools']); // a hand-made grant is left alone
});

it('lets an Exam Officer see their school\'s courses and an HOD manage their own department', function () {
    $this->seed(RolePermissionSeeder::class);

    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);
    $other = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => null]);
    $foreign = Course::factory()->create(['level_code' => null]);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id]);
    $otherStudent = Student::factory()->create(['school_id' => $school->id, 'department_id' => $other->id]);

    $officer = staffWithRole('Exam Officer', $school);
    $hod = staffWithRole('HOD', $school, $department);

    expect($officer->can('viewAny', Course::class))->toBeTrue()
        ->and($officer->can('view', $course))->toBeTrue()
        ->and($officer->can('view', $foreign))->toBeFalse() // never another school's
        ->and($officer->can('update', $student))->toBeTrue()
        ->and($hod->can('view', $course))->toBeTrue()
        ->and($hod->can('assignLecturers', $course))->toBeTrue()
        ->and($hod->can('update', $student))->toBeTrue()
        ->and($hod->can('update', $otherStudent))->toBeFalse(); // only their own department
});
