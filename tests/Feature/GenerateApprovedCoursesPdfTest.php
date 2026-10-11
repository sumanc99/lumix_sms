<?php

use App\Actions\GenerateApprovedCoursesPdf;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\LevelSeeder;
use Illuminate\Support\Facades\Storage;

function approvedCoursesScenario(array $schoolAttributes = []): array
{
    $school = School::factory()->create($schoolAttributes + ['name' => 'Crestwood University']);
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id, 'name' => 'Faculty of Science']);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id, 'name' => 'Computer Science']);
    $admin = User::factory()->create(['school_id' => $school->id, 'name' => 'Dr. Grace Okafor', 'role' => UserRole::Admin]);
    $session = AcademicSession::factory()->current()->create([
        'school_id' => $school->id, 'name' => '2026/2027 - First Semester', 'academic_year' => '2026/2027', 'semester' => 'first',
    ]);
    $student = Student::factory()->create([
        'school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L', 'name' => 'Gay Hahn', 'matric_number' => 'CSC/1/003',
    ]);

    $register = function (Student $for, string $code, string $status = 'approved', ?AcademicSession $in = null, array $courseAttributes = [], array $registration = []) use ($school, $department, $session): CourseRegistration {
        return CourseRegistration::factory()->create([
            'student_id' => $for->id,
            'academic_session_id' => ($in ?? $session)->id,
            'status' => $status,
            'course_id' => Course::factory()->create($courseAttributes + [
                'school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L', 'code' => $code, 'credit_units' => 3,
            ])->id,
        ] + $registration);
    };

    $submission = CourseRegistrationSubmission::factory()->create([
        'student_id' => $student->id, 'academic_session_id' => $session->id, 'status' => 'approved', 'reviewed_at' => now(), 'reviewed_by' => $admin->id,
    ]);

    return compact('school', 'faculty', 'department', 'session', 'student', 'submission', 'register', 'admin');
}

it('builds a real A4 PDF', function () {
    ['student' => $student, 'session' => $session, 'register' => $register] = approvedCoursesScenario();
    $register($student, 'CSC201');

    $pdf = app(GenerateApprovedCoursesPdf::class)->handle($student, $session);

    expect($pdf->output())->toStartWith('%PDF');
});

it('prints only this student\'s approved courses for the semester, never pending, rejected or others\'', function () {
    ['submission' => $submission, 'student' => $student, 'session' => $session, 'department' => $department, 'register' => $register] = approvedCoursesScenario();

    $register($student, 'CSC202');
    $register($student, 'CSC201');
    $register($student, 'CSC301', 'pending');
    $register($student, 'CSC302', 'rejected');
    $register($student, 'CSC303', 'approved', AcademicSession::factory()->create(['school_id' => $student->school_id]));
    $other = Student::factory()->create(['school_id' => $student->school_id, 'department_id' => $department->id, 'level' => '200L']);
    $register($other, 'CSC401');

    $courses = app(GenerateApprovedCoursesPdf::class)->viewData($student, $session)['semesters']->first()['courses'];

    expect($courses->pluck('code')->all())->toBe(['CSC201', 'CSC202']);
});

it('shows a "not yet approved" semester instead of throwing, and picks it up once approved', function () {
    ['submission' => $submission, 'register' => $register, 'school' => $school, 'student' => $student, 'session' => $session] = approvedCoursesScenario();

    foreach ([CourseRegistrationSubmission::DRAFT, CourseRegistrationSubmission::SUBMITTED, CourseRegistrationSubmission::REJECTED] as $status) {
        $submission->update(['status' => $status]);

        $semester = app(GenerateApprovedCoursesPdf::class)->viewData($student, $session)['semesters']->first();

        expect($semester['approved'])->toBeFalse()->and($semester['courses'])->toBeEmpty();
    }

    $approver = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin]);
    $register($student, 'CSC201', 'pending');
    $submission->update(['status' => CourseRegistrationSubmission::SUBMITTED]);
    $submission->fresh()->approve($approver);

    $semester = app(GenerateApprovedCoursesPdf::class)->viewData($student, $session)['semesters']->first();

    expect($semester['approved'])->toBeTrue()->and($semester['courses']->pluck('code')->all())->toBe(['CSC201']);
});

it('adds a second section for the sibling semester, approved independently', function () {
    ['student' => $student, 'session' => $session, 'school' => $school, 'admin' => $admin, 'register' => $register] = approvedCoursesScenario();
    $register($student, 'CSC201', 'approved', null, ['title' => 'Data Structures']);

    $second = AcademicSession::factory()->create([
        'school_id' => $school->id, 'name' => '2026/2027 - Second Semester', 'academic_year' => '2026/2027', 'semester' => 'second',
    ]);
    $secondCourse = Course::factory()->create(['school_id' => $school->id, 'department_id' => $student->department_id, 'level_code' => '200L', 'code' => 'CSC210', 'title' => 'Algorithms']);
    $secondSubmission = CourseRegistrationSubmission::factory()->create(['student_id' => $student->id, 'academic_session_id' => $second->id, 'status' => 'approved', 'reviewed_by' => $admin->id]);
    CourseRegistration::factory()->create(['student_id' => $student->id, 'academic_session_id' => $second->id, 'course_id' => $secondCourse->id, 'status' => 'approved']);

    $data = app(GenerateApprovedCoursesPdf::class)->viewData($student, $session);

    expect($data['semesters'])->toHaveCount(2)
        ->and($data['semesters'][0]['label'])->toBe('First Semester')
        ->and($data['semesters'][0]['courses']->pluck('code')->all())->toBe(['CSC201'])
        ->and($data['semesters'][1]['label'])->toBe('Second Semester')
        ->and($data['semesters'][1]['approved'])->toBeTrue()
        ->and($data['semesters'][1]['courses']->pluck('code')->all())->toBe(['CSC210']);

    $html = view('pdf.approved-courses', $data)->render();

    expect($html)->toContain('First Semester')->toContain('Second Semester')
        ->toContain('Data Structures')->toContain('Algorithms');
});

it('has only one section when the session has no sibling semester', function () {
    ['student' => $student, 'session' => $session] = approvedCoursesScenario();

    expect(app(GenerateApprovedCoursesPdf::class)->viewData($student, $session)['semesters'])->toHaveCount(1);
});

it('shows the student, session, semester, course details and total units', function () {
    ['student' => $student, 'session' => $session, 'register' => $register] = approvedCoursesScenario();
    $register($student, 'CSC201', 'approved', null, ['title' => 'Data Structures', 'credit_units' => 3]);
    $register($student, 'GST208', 'approved', null, ['title' => 'Entrepreneurship', 'credit_units' => 2, 'department_id' => null, 'is_elective' => true]);
    $register($student, 'CSC101', 'approved', null, ['title' => 'Intro to Computing', 'credit_units' => 3], ['is_carryover' => true]);

    $data = app(GenerateApprovedCoursesPdf::class)->viewData($student, $session);
    $semester = $data['semesters']->first();
    $html = view('pdf.approved-courses', $data)->render();

    expect($semester['totalUnits'])->toBe(8)
        ->and($semester['courses']->pluck('type', 'code')->all())->toBe(['CSC101' => 'Carryover', 'CSC201' => 'Core', 'GST208' => 'Elective'])
        ->and($html)->toContain('Crestwood University')->toContain('Gay Hahn')->toContain('CSC/1/003')
        ->toContain('Faculty of Science')->toContain('Computer Science')->toContain('200 Level')
        ->toContain('2026/2027')->toContain('First Semester')
        ->toContain('S/N')->toContain('Course Code')->toContain('Course Title')->toContain('Credit Unit')
        ->toContain('Data Structures')->toContain('Total Credit Units');
});

it('takes the school name and logo from the school record', function () {
    Storage::fake('public');
    Storage::disk('public')->put('school-logos/logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    ['student' => $student, 'session' => $session] = approvedCoursesScenario(['name' => 'Lakeside College', 'logo_path' => 'school-logos/logo.png']);

    $data = app(GenerateApprovedCoursesPdf::class)->viewData($student, $session);

    expect($data['schoolName'])->toBe('Lakeside College')
        ->and($data['logo'])->toStartWith('data:image/png;base64,')
        ->and(app(GenerateApprovedCoursesPdf::class)->handle($student, $session)->output())->toStartWith('%PDF');
});

it('prints exactly one blank signature space for the HOD, not one per semester', function () {
    ['student' => $student, 'session' => $session, 'school' => $school, 'admin' => $admin, 'register' => $register] = approvedCoursesScenario();
    $register($student, 'CSC201');

    $second = AcademicSession::factory()->create([
        'school_id' => $school->id, 'name' => '2026/2027 - Second Semester', 'academic_year' => '2026/2027', 'semester' => 'second',
    ]);
    $secondCourse = Course::factory()->create(['school_id' => $school->id, 'department_id' => $student->department_id, 'level_code' => '200L', 'code' => 'CSC210']);
    CourseRegistrationSubmission::factory()->create(['student_id' => $student->id, 'academic_session_id' => $second->id, 'status' => 'approved', 'reviewed_by' => $admin->id]);
    CourseRegistration::factory()->create(['student_id' => $student->id, 'academic_session_id' => $second->id, 'course_id' => $secondCourse->id, 'status' => 'approved']);

    $html = view('pdf.approved-courses', app(GenerateApprovedCoursesPdf::class)->viewData($student, $session))->render();

    expect(substr_count($html, 'Head of Department'))->toBe(1)
        ->and(substr_count($html, 'class="signature-line"'))->toBe(2)
        ->and($html)->toContain('Date');
});

it('names the file after the student and academic year', function () {
    ['student' => $student, 'session' => $session] = approvedCoursesScenario();

    expect(GenerateApprovedCoursesPdf::fileName($student, $session))->toBe('approved-courses-csc1003-20262027.pdf');
});
