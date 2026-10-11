<?php

use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\Gate;

/**
 * School Admin registers and manages students in full; the Exam Officer's
 * student management is view + update only - registering and deleting
 * student records stays School Admin's job.
 */
function studentPolicyScenario(): array
{
    $school = School::factory()->create();
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin]);
    $officer = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::ExamOfficer]);
    $student = Student::factory()->create(['school_id' => $school->id]);

    return compact('school', 'admin', 'officer', 'student');
}

it('lets the Admin create, view, update and delete students of their own school', function () {
    ['admin' => $admin, 'student' => $student] = studentPolicyScenario();

    expect(Gate::forUser($admin)->allows('create', Student::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $student))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $student))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $student))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('deleteAny', Student::class))->toBeTrue();
});

it('lets the Exam Officer view and update students of their own school, but not create or delete them', function () {
    ['officer' => $officer, 'student' => $student] = studentPolicyScenario();

    expect(Gate::forUser($officer)->allows('view', $student))->toBeTrue()
        ->and(Gate::forUser($officer)->allows('update', $student))->toBeTrue()
        ->and(Gate::forUser($officer)->allows('create', Student::class))->toBeFalse()
        ->and(Gate::forUser($officer)->allows('delete', $student))->toBeFalse()
        ->and(Gate::forUser($officer)->allows('deleteAny', Student::class))->toBeFalse();
});

it('keeps the Exam Officer scoped to their own school', function () {
    ['officer' => $officer] = studentPolicyScenario();

    $foreignStudent = Student::factory()->create(['school_id' => School::factory()->create()->id]);

    expect(Gate::forUser($officer)->allows('view', $foreignStudent))->toBeFalse()
        ->and(Gate::forUser($officer)->allows('update', $foreignStudent))->toBeFalse();
});
