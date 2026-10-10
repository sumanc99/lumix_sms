<?php

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;

function staffAccount(UserRole $role, array $attributes = []): User
{
    $school = School::factory()->create();

    return User::factory()->staff()->create($attributes + ['school_id' => $school->id, 'role' => $role]);
}

function studentAccount(): Student
{
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);

    return Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id]);
}

/** Forgets everyone signed in so far in this test, as a fresh browser would. */
function freshBrowser(mixed $test): void
{
    foreach (['web', 'student'] as $guard) {
        auth()->guard($guard)->logout();
    }

    $test->flushSession();
}

function signIn(mixed $test, string $email, string $password = 'password')
{
    return $test->post(route('login.store'), ['email' => $email, 'password' => $password]);
}

it('sends each kind of account to its own panel', function (UserRole $role, string $panel) {
    $user = staffAccount($role);

    signIn($this, $user->email)->assertRedirect(url($panel));

    $this->assertAuthenticatedAs($user, 'web');
})->with([
    'Super Admin' => [UserRole::SuperAdmin, 'lumix'],
    'Admin' => [UserRole::Admin, 'admin'],
    'Exam Officer' => [UserRole::ExamOfficer, 'staff'],
]);

it('signs a student in on the student guard and sends them straight to the CBT screens', function () {
    $student = studentAccount();

    signIn($this, $student->email)->assertRedirect(route('student.cbt.index'));

    $this->assertAuthenticatedAs($student, 'student');
    $this->assertGuest('web');
});

it('sends an Admin straight to the Admin panel, never asking them to choose, even though they may also enter the Staff panel', function () {
    $user = staffAccount(UserRole::Admin);

    signIn($this, $user->email)->assertRedirect(url('admin'));

    // revisiting the login page later still goes through panel.choose (one hop), which
    // itself now sends an Admin straight on rather than rendering the chooser
    $this->actingAs($user)->get(route('login'))->assertRedirect(route('panel.choose'));
    $this->actingAs($user)->get(route('panel.choose'))->assertRedirect(url('admin'));
});

it('keeps a deactivated account out of every panel, even with valid credentials', function () {
    $user = staffAccount(UserRole::ExamOfficer, ['is_active' => false]);

    signIn($this, $user->email)->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest('web');

    // and a session that already exists is refused too
    $this->actingAs($user)->get('/staff')->assertForbidden();
});

it('gives the same generic failure for a wrong password, an unknown email and the wrong kind of account', function () {
    $staff = staffAccount(UserRole::ExamOfficer);
    $student = studentAccount();

    foreach ([[$staff->email, 'wrong'], [$student->email, 'wrong'], ['nobody@example.test', 'password']] as [$email, $password]) {
        signIn($this, $email, $password)->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    $this->assertGuest('web');
    $this->assertGuest('student');
});

it('refuses an Exam Officer the School Admin and Lumix panels', function () {
    $this->actingAs(staffAccount(UserRole::ExamOfficer));

    $this->get('/admin')->assertForbidden();
    $this->get('/lumix')->assertForbidden();
});

it('refuses a School Admin the Lumix panel, but allows the Staff panel (CBTs and course registrations)', function () {
    $this->actingAs(staffAccount(UserRole::Admin));

    $this->get('/lumix')->assertForbidden();
    expect($this->get('/staff')->status())->not->toBe(403);
});

it('does not treat a signed-in student as signed in to any staff panel', function () {
    $this->actingAs(studentAccount(), 'student');

    $this->get('/staff')->assertRedirect(route('filament.staff.auth.login'));
    $this->get('/admin')->assertRedirect(route('filament.admin.auth.login'));
    $this->get('/lumix')->assertRedirect(route('filament.lumix.auth.login'));
});

it('forwards every panel\'s old login address to the shared login page', function () {
    foreach (['lumix', 'admin', 'staff', 'student'] as $panel) {
        $this->get("/{$panel}/login")->assertRedirect(route('login'));
    }
});

it('sends people back to the address they wanted only when they may open it', function () {
    $examOfficer = staffAccount(UserRole::ExamOfficer);

    foreach ([
        [url('/staff/courses'), url('/staff/courses')],
        [url('/admin/users'), url('staff')], // not theirs: ignored
        ['https://elsewhere.example/staff', url('staff')], // another site: ignored
    ] as [$intended, $expected]) {
        freshBrowser($this);
        $this->withSession(['url.intended' => $intended]);

        signIn($this, $examOfficer->email)->assertRedirect($expected);
    }
});

it('lets a student return to the CBT screens they were sent from', function () {
    $student = studentAccount();

    $this->withSession(['url.intended' => url('/cbt/attempts/1')]);
    signIn($this, $student->email)->assertRedirect(url('/cbt/attempts/1'));
});

it('stays signed in as one account only', function () {
    $staff = staffAccount(UserRole::ExamOfficer);
    $student = studentAccount();

    signIn($this, $student->email);
    $this->assertAuthenticatedAs($student, 'student');

    // the same browser then signs in as staff: the student session is dropped
    auth()->guard('web')->logout();
    signIn($this, $staff->email);

    $this->assertAuthenticatedAs($staff, 'web');
    $this->assertGuest('student');
});

it('sends a signed-in visitor of the login page on to their panel, and signs out of every guard', function () {
    $user = staffAccount(UserRole::ExamOfficer);

    $this->actingAs($user)->get(route('login'))->assertRedirect(route('panel.choose'));
    $this->actingAs($user)->get(route('panel.choose'))->assertRedirect(url('staff'));

    $this->post(route('panel.logout'))->assertRedirect(route('login'));
    $this->assertGuest('web');
});

it('lands on the shared login after signing out of a panel', function () {
    $user = staffAccount(UserRole::ExamOfficer);

    $this->actingAs($user)->post('/staff/logout')->assertRedirect(route('login'));
    $this->assertGuest('web');
});

it('has no password reset by email: an administrator changes passwords', function () {
    expect(Route::has('password.request'))->toBeFalse()->and(Route::has('password.email'))->toBeFalse();

    $this->get('/forgot-password')->assertNotFound();
    $this->get(route('login'))->assertInertia(fn ($page) => $page->component('auth/login')->missing('canResetPassword'));
});

it('keeps the staff of a deactivated school out of every panel, even with valid credentials', function () {
    $user = staffAccount(UserRole::ExamOfficer);
    $user->school->update(['is_active' => false]);

    signIn($this, $user->email)->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest('web');

    $this->actingAs($user)->get('/staff')->assertForbidden(); // and a session that already exists
});

it('keeps the students of a deactivated school out of the panel and the CBT screens', function () {
    $student = studentAccount();
    $student->school->update(['is_active' => false]);

    signIn($this, $student->email)->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest('student');

    // already signed in when the school is deactivated: signed out on the next request
    $this->actingAs($student, 'student')->get('/cbt')->assertRedirect(route('login'));
    $this->assertGuest('student');
});

it('does not let a deactivated school affect the Super Admin, who belongs to no school', function () {
    School::factory()->create(['is_active' => false]);
    $superAdmin = User::factory()->staff()->create(['school_id' => null, 'role' => UserRole::SuperAdmin]);

    signIn($this, $superAdmin->email)->assertRedirect(url('lumix'));
});
