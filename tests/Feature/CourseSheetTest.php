<?php

use App\Actions\BuildCourseSheet;
use App\Actions\GenerateCourseSheetPdf;
use App\Actions\GenerateCourseSheetXlsx;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\LevelSeeder;
use Illuminate\Auth\Access\AuthorizationException;

function courseSheetScenario(): array
{
    $school = School::factory()->create(['name' => 'Crestwood University']);
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id, 'name' => 'Faculty of Science', 'programme_type' => 'degree']);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id, 'name' => 'Computer Science', 'programme_type' => 'degree']);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'name' => '2026/2027 - First Semester', 'semester' => 'first']);

    $staff = fn (UserRole $role, string $name) => User::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'name' => $name, 'role' => $role]);

    $course = Course::factory()->create([
        'school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L', 'code' => 'CSC201', 'title' => 'Data Structures',
    ]);
    $officer = $staff(UserRole::ExamOfficer, 'Dr. Ada Eze');

    $register = function (string $name, string $status = 'approved', ?Course $for = null, ?AcademicSession $in = null) use ($school, $department, $course, $session): Student {
        $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L', 'name' => $name]);
        CourseRegistration::factory()->create([
            'student_id' => $student->id, 'course_id' => ($for ?? $course)->id, 'academic_session_id' => ($in ?? $session)->id, 'status' => $status,
        ]);

        return $student;
    };

    return compact('school', 'faculty', 'department', 'session', 'course', 'officer', 'staff', 'register');
}

it('lists the course details and only the approved students of that course and session, by name', function () {
    ['course' => $course, 'officer' => $officer, 'register' => $register, 'school' => $school] = courseSheetScenario();
    $register('Zainab Bello');
    $register('Ada Obi');
    $register('Pending Student', 'pending');
    $register('Rejected Student', 'rejected');
    $register('Other Course Student', 'approved', Course::factory()->create(['school_id' => $school->id, 'department_id' => $course->department_id, 'level_code' => '200L']));
    $register('Old Session Student', 'approved', null, AcademicSession::factory()->create(['school_id' => $school->id]));

    $sheet = app(BuildCourseSheet::class)->handle($course, $officer);

    expect($sheet['students']->pluck('name')->all())->toBe(['Ada Obi', 'Zainab Bello'])
        ->and($sheet)->toMatchArray([
            'schoolName' => 'Crestwood University', 'faculty' => 'Faculty of Science', 'department' => 'Computer Science (Degree)',
            'courseCode' => 'CSC201', 'courseTitle' => 'Data Structures', 'preparedByName' => 'Dr. Ada Eze',
            'session' => '2026/2027 - First Semester', 'semester' => 'First Semester', 'level' => '200 Level', 'showDepartment' => false,
        ]);
});

it('labels a faculty elective and shows each student\'s department', function () {
    ['school' => $school, 'faculty' => $faculty, 'department' => $department, 'officer' => $officer] = courseSheetScenario();
    $facultyElective = Course::factory()->facultyElective($faculty)->create(['school_id' => $school->id, 'level_code' => '200L']);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L', 'name' => 'Elective Student']);
    CourseRegistration::factory()->create(['student_id' => $student->id, 'course_id' => $facultyElective->id, 'academic_session_id' => AcademicSession::currentFor($school->id)->id, 'status' => 'approved']);

    $forFaculty = app(BuildCourseSheet::class)->handle($facultyElective, $officer);

    expect($forFaculty)->toMatchArray(['faculty' => 'Faculty of Science', 'department' => 'Faculty elective (shared)', 'showDepartment' => true])
        ->and($forFaculty['students']->first()['department'])->toBe('Computer Science (Degree)');
});

it('lets the Admin or Exam Officer of the course\'s school generate it, and nobody else', function () {
    ['course' => $course, 'officer' => $officer, 'staff' => $staff, 'school' => $school] = courseSheetScenario();
    $admin = $staff(UserRole::Admin, 'Dr. Admin');
    $foreignOfficer = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::ExamOfficer]);

    $can = fn (User $u) => $u->can('generateSheets', $course);

    expect($can($officer))->toBeTrue()
        ->and($can($admin))->toBeTrue()
        ->and($can($foreignOfficer))->toBeFalse()
        ->and(fn () => app(BuildCourseSheet::class)->handle($course, $foreignOfficer))->toThrow(AuthorizationException::class)
        ->and(app(BuildCourseSheet::class)->handle($course, $admin)['preparedByName'])->toBe('Dr. Admin');
});

it('has nothing to list without a current session', function () {
    ['course' => $course, 'officer' => $officer, 'session' => $session] = courseSheetScenario();
    $session->update(['is_current' => false]);

    expect(fn () => app(BuildCourseSheet::class)->handle($course, $officer))->toThrow(DomainException::class);
});

it('builds A4 PDFs of the attendance and CA sheets with the chosen columns', function () {
    ['course' => $course, 'officer' => $officer, 'register' => $register] = courseSheetScenario();
    $register('Ada Obi');
    $sheet = app(BuildCourseSheet::class)->handle($course, $officer);
    $generator = app(GenerateCourseSheetPdf::class);

    $attendance = view('pdf.attendance-sheet', $sheet + ['dates' => 8])->render();
    $ca = view('pdf.ca-sheet', $sheet + ['assessments' => 3, 'maxScore' => 20])->render();

    expect($generator->attendance($sheet, 8)->output())->toStartWith('%PDF')
        ->and($generator->ca($sheet, 3, 20)->output())->toStartWith('%PDF')
        ->and($attendance)->toContain('Attendance Sheet')->toContain('Student Name')->toContain('Matric Number')->toContain('Crestwood University')
        ->and(substr_count($attendance, 'class="date mark"'))->toBe(8)
        ->and($ca)->toContain('Continuous Assessment')->toContain('CA 3')->toContain('(/20)')->toContain('(/60)')->not->toContain('CA 4');
});

it('builds editable Excel files with real mark cells and live totals', function () {
    ['course' => $course, 'officer' => $officer, 'register' => $register] = courseSheetScenario();
    $register('Ada Obi');
    $register('Bola Ige');
    $sheet = app(BuildCourseSheet::class)->handle($course, $officer);

    $sheetXml = function (string $path): string {
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        return $xml;
    };

    $attendance = $sheetXml(app(GenerateCourseSheetXlsx::class)->attendance($sheet, 4));
    $ca = $sheetXml(app(GenerateCourseSheetXlsx::class)->ca($sheet, 3, 20));

    expect($attendance)->toContain('Ada Obi')->toContain('CSC201')->toContain('Date 4')
        ->toContain('COUNTIF(D10:G10,&quot;P&quot;)')->toContain('COUNTIF(D11:G11,&quot;P&quot;)')
        ->and($attendance)->toContain('orientation="landscape" paperSize="9"')
        ->and($ca)->toContain('CA 3 (/20)')->toContain('Total CA (/60)')->toContain('SUM(D10:F10)')->toContain('SUM(D11:F11)')
        ->and($ca)->toContain('orientation="portrait" paperSize="9"');
});

it('names the files after the sheet, course and session', function () {
    ['course' => $course, 'officer' => $officer] = courseSheetScenario();
    $sheet = app(BuildCourseSheet::class)->handle($course, $officer);

    expect(BuildCourseSheet::fileName('attendance-sheet', $sheet, 'pdf'))->toBe('attendance-sheet-csc201-20262027-first-semester.pdf')
        ->and(BuildCourseSheet::fileName('ca-sheet', $sheet, 'xlsx'))->toBe('ca-sheet-csc201-20262027-first-semester.xlsx');
});
