<?php

use App\Actions\GenerateApprovedCoursesPdf;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\LevelSeeder;
use Illuminate\Support\Facades\Storage;

function approvedCoursesScenario(array $schoolAttributes = []): array
{
    $school = School::factory()->create($schoolAttributes + ['name' => 'Crestwood University']);
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id, 'name' => 'Faculty of Science']);
    $hod = User::factory()->create(['school_id' => $school->id, 'name' => 'Dr. Grace Okafor']);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id, 'name' => 'Computer Science', 'hod_id' => $hod->id]);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'name' => '2026/2027 - First Semester', 'semester' => 'first']);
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
        'student_id' => $student->id, 'academic_session_id' => $session->id, 'status' => 'approved', 'reviewed_at' => now(),
    ]);

    return compact('school', 'faculty', 'department', 'session', 'student', 'submission', 'register', 'hod');
}

it('builds a real A4 PDF for an approved course list', function () {
    ['submission' => $submission, 'register' => $register] = approvedCoursesScenario();
    $register($submission->student, 'CSC201');

    $pdf = app(GenerateApprovedCoursesPdf::class)->handle($submission);

    expect($pdf->output())->toStartWith('%PDF');
});

it('prints only this student\'s approved courses for the session, never pending, rejected or others\'', function () {
    ['submission' => $submission, 'student' => $student, 'session' => $session, 'department' => $department, 'register' => $register] = approvedCoursesScenario();

    $register($student, 'CSC202');
    $register($student, 'CSC201');
    $register($student, 'CSC301', 'pending');
    $register($student, 'CSC302', 'rejected');
    $register($student, 'CSC303', 'approved', AcademicSession::factory()->create(['school_id' => $student->school_id]));
    $other = Student::factory()->create(['school_id' => $student->school_id, 'department_id' => $department->id, 'level' => '200L']);
    $register($other, 'CSC401');

    $courses = app(GenerateApprovedCoursesPdf::class)->viewData($submission)['courses'];

    expect($courses->pluck('code')->all())->toBe(['CSC201', 'CSC202']);
});

it('only prints once the whole registration is approved, whether the HOD or an Admin approved it', function () {
    ['submission' => $submission, 'register' => $register, 'school' => $school, 'student' => $student] = approvedCoursesScenario();
    $generator = app(GenerateApprovedCoursesPdf::class);

    foreach ([CourseRegistrationSubmission::DRAFT, CourseRegistrationSubmission::SUBMITTED, CourseRegistrationSubmission::REJECTED] as $status) {
        $submission->update(['status' => $status]);

        expect(fn () => $generator->viewData($submission->fresh()))->toThrow(DomainException::class);
    }

    // an Admin approves through the same workflow, and it prints just the same
    $admin = User::factory()->create(['school_id' => $school->id]);
    $admin->roles()->attach(Role::firstOrCreate(['name' => 'Admin']));
    $register($student, 'CSC201', 'pending');
    $submission->update(['status' => CourseRegistrationSubmission::SUBMITTED]);
    $submission->fresh()->approve($admin);

    expect($generator->viewData($submission->fresh())['courses']->pluck('code')->all())->toBe(['CSC201']);
});

it('shows the student, session, semester, course details and total units', function () {
    ['submission' => $submission, 'register' => $register, 'student' => $student] = approvedCoursesScenario();
    $register($student, 'CSC201', 'approved', null, ['title' => 'Data Structures', 'credit_units' => 3]);
    $register($student, 'GST208', 'approved', null, ['title' => 'Entrepreneurship', 'credit_units' => 2, 'department_id' => null, 'is_elective' => true]);
    $register($student, 'CSC101', 'approved', null, ['title' => 'Intro to Computing', 'credit_units' => 3], ['is_carryover' => true]);

    $data = app(GenerateApprovedCoursesPdf::class)->viewData($submission);
    $html = view('pdf.approved-courses', $data)->render();

    expect($data['totalUnits'])->toBe(8)
        ->and($data['courses']->pluck('type', 'code')->all())->toBe(['CSC101' => 'Carryover', 'CSC201' => 'Core', 'GST208' => 'Elective'])
        ->and($html)->toContain('Crestwood University')->toContain('Gay Hahn')->toContain('CSC/1/003')
        ->toContain('Faculty of Science')->toContain('Computer Science')->toContain('200 Level')
        ->toContain('2026/2027 - First Semester')->toContain('First Semester')
        ->toContain('S/N')->toContain('Course Code')->toContain('Course Title')->toContain('Credit Unit')
        ->toContain('Data Structures')->toContain('Total Credit Units')->toContain('HOD Signature');
});

it('takes the school name and logo from the school record', function () {
    Storage::fake('public');
    Storage::disk('public')->put('school-logos/logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    ['submission' => $submission] = approvedCoursesScenario(['name' => 'Lakeside College', 'logo_path' => 'school-logos/logo.png']);

    $data = app(GenerateApprovedCoursesPdf::class)->viewData($submission);

    expect($data['schoolName'])->toBe('Lakeside College')
        ->and($data['logo'])->toStartWith('data:image/png;base64,')
        ->and(app(GenerateApprovedCoursesPdf::class)->handle($submission)->output())->toStartWith('%PDF');
});

it('leaves the HOD signature space blank for now, and shows a stored signature image when one is supplied', function () {
    ['submission' => $submission, 'hod' => $hod] = approvedCoursesScenario();

    $blank = app(GenerateApprovedCoursesPdf::class)->viewData($submission);
    $blankHtml = view('pdf.approved-courses', $blank)->render();

    expect($blank['signatureImage'])->toBeNull()
        ->and($blank['hodName'])->toBe($hod->name)
        ->and($blankHtml)->toContain('signature-space')->not->toContain('class="signature-space"><img')
        ->and(substr_count($blankHtml, '<img'))->toBe(0);

    // the future feature only has to return an image from this one method
    $withSignature = new class extends GenerateApprovedCoursesPdf
    {
        protected function hodSignatureFor(?User $hod): ?string
        {
            return 'data:image/png;base64,AAAA';
        }
    };

    $html = view('pdf.approved-courses', $withSignature->viewData($submission))->render();

    expect($html)->toContain('<img src="data:image/png;base64,AAAA"');
});

it('names the file after the student and session', function () {
    ['submission' => $submission] = approvedCoursesScenario();

    expect(GenerateApprovedCoursesPdf::fileName($submission))->toBe('approved-courses-csc1003-20262027-first-semester.pdf');
});
