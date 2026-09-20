<?php

use App\Actions\BuildCourseSheet;
use App\Actions\GenerateCourseSheetPdf;
use App\Actions\GenerateCourseSheetXlsx;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\LevelSeeder;
use Illuminate\Auth\Access\AuthorizationException;

function courseSheetScenario(): array
{
    $school = School::factory()->create(['name' => 'Crestwood University']);
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id, 'name' => 'Faculty of Science']);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id, 'name' => 'Computer Science']);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'name' => '2026/2027 - First Semester', 'semester' => 'first']);
    $role = Role::firstOrCreate(['name' => 'Lecturer']);

    $lecturer = fn (string $name) => tap(User::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'name' => $name]), fn (User $u) => $u->roles()->attach($role));

    $course = Course::factory()->create([
        'school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L', 'code' => 'CSC201', 'title' => 'Data Structures',
    ]);
    $mine = $lecturer('Dr. Ada Eze');
    $course->assignLecturers([$mine->id]);

    $register = function (string $name, string $status = 'approved', ?Course $for = null, ?AcademicSession $in = null) use ($school, $department, $course, $session): Student {
        $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L', 'name' => $name]);
        CourseRegistration::factory()->create([
            'student_id' => $student->id, 'course_id' => ($for ?? $course)->id, 'academic_session_id' => ($in ?? $session)->id, 'status' => $status,
        ]);

        return $student;
    };

    return compact('school', 'faculty', 'department', 'session', 'course', 'mine', 'lecturer', 'register');
}

it('lists the course details and only the approved students of that course and session, by name', function () {
    ['course' => $course, 'mine' => $lecturer, 'register' => $register, 'school' => $school] = courseSheetScenario();
    $register('Zainab Bello');
    $register('Ada Obi');
    $register('Pending Student', 'pending');
    $register('Rejected Student', 'rejected');
    $register('Other Course Student', 'approved', Course::factory()->create(['school_id' => $school->id, 'department_id' => $course->department_id, 'level_code' => '200L']));
    $register('Old Session Student', 'approved', null, AcademicSession::factory()->create(['school_id' => $school->id]));

    $sheet = app(BuildCourseSheet::class)->handle($course, $lecturer);

    expect($sheet['students']->pluck('name')->all())->toBe(['Ada Obi', 'Zainab Bello'])
        ->and($sheet)->toMatchArray([
            'schoolName' => 'Crestwood University', 'faculty' => 'Faculty of Science', 'department' => 'Computer Science',
            'courseCode' => 'CSC201', 'courseTitle' => 'Data Structures', 'lecturerName' => 'Dr. Ada Eze',
            'session' => '2026/2027 - First Semester', 'semester' => 'First Semester', 'level' => '200 Level', 'showDepartment' => false,
        ]);
});

it('labels shared electives and shows each student\'s department', function () {
    ['school' => $school, 'faculty' => $faculty, 'mine' => $lecturer, 'register' => $register] = courseSheetScenario();
    $facultyElective = Course::factory()->facultyElective($faculty)->create(['school_id' => $school->id, 'level_code' => '200L']);
    $schoolElective = Course::factory()->schoolElective()->create(['school_id' => $school->id, 'level_code' => '200L']);
    $facultyElective->assignLecturers([$lecturer->id]);
    $schoolElective->assignLecturers([$lecturer->id]);
    $register('Elective Student', 'approved', $schoolElective);

    $forFaculty = app(BuildCourseSheet::class)->handle($facultyElective, $lecturer);
    $forSchool = app(BuildCourseSheet::class)->handle($schoolElective, $lecturer);

    expect($forFaculty)->toMatchArray(['faculty' => 'Faculty of Science', 'department' => 'Faculty elective (shared)', 'showDepartment' => true])
        ->and($forSchool)->toMatchArray(['faculty' => 'All faculties', 'department' => 'School-wide elective', 'showDepartment' => true])
        ->and($forSchool['students']->first()['department'])->toBe('Computer Science');
});

it('lets every lecturer assigned to the course generate it, and nobody else', function () {
    ['course' => $course, 'mine' => $mine, 'lecturer' => $lecturer, 'school' => $school, 'department' => $department] = courseSheetScenario();
    $coLecturer = $lecturer('Dr. Co Lecturer');
    $stranger = $lecturer('Dr. Not Assigned');
    $course->assignLecturers([$mine->id, $coLecturer->id]);

    $hod = User::factory()->create(['school_id' => $school->id, 'department_id' => $department->id]);
    $hod->roles()->attach(Role::firstOrCreate(['name' => 'HOD']));
    $foreign = User::factory()->create(['school_id' => School::factory()->create()->id]);
    $foreign->roles()->attach(Role::firstWhere('name', 'Lecturer'));

    $can = fn (User $u) => $u->can('generateSheets', $course);

    expect($can($mine))->toBeTrue()
        ->and($can($coLecturer))->toBeTrue()
        ->and($can($stranger))->toBeFalse()
        ->and($can($hod))->toBeFalse()
        ->and($can($foreign))->toBeFalse()
        ->and(fn () => app(BuildCourseSheet::class)->handle($course, $stranger))->toThrow(AuthorizationException::class)
        ->and(app(BuildCourseSheet::class)->handle($course, $coLecturer)['lecturerName'])->toBe('Dr. Co Lecturer');
});

it('only counts the current session\'s assignment', function () {
    ['course' => $course, 'mine' => $mine, 'school' => $school] = courseSheetScenario();

    AcademicSession::factory()->create(['school_id' => $school->id, 'is_current' => true]); // a new semester starts

    expect($mine->can('generateSheets', $course))->toBeFalse();
});

it('has nothing to list without a current session', function () {
    ['course' => $course, 'mine' => $mine, 'session' => $session] = courseSheetScenario();
    $session->update(['is_current' => false]);

    expect(fn () => app(BuildCourseSheet::class)->handle($course, $mine))->toThrow(AuthorizationException::class);
});

it('builds A4 PDFs of the attendance and CA sheets with the chosen columns', function () {
    ['course' => $course, 'mine' => $lecturer, 'register' => $register] = courseSheetScenario();
    $register('Ada Obi');
    $sheet = app(BuildCourseSheet::class)->handle($course, $lecturer);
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
    ['course' => $course, 'mine' => $lecturer, 'register' => $register] = courseSheetScenario();
    $register('Ada Obi');
    $register('Bola Ige');
    $sheet = app(BuildCourseSheet::class)->handle($course, $lecturer);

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
    ['course' => $course, 'mine' => $lecturer] = courseSheetScenario();
    $sheet = app(BuildCourseSheet::class)->handle($course, $lecturer);

    expect(BuildCourseSheet::fileName('attendance-sheet', $sheet, 'pdf'))->toBe('attendance-sheet-csc201-20262027-first-semester.pdf')
        ->and(BuildCourseSheet::fileName('ca-sheet', $sheet, 'xlsx'))->toBe('ca-sheet-csc201-20262027-first-semester.xlsx');
});
