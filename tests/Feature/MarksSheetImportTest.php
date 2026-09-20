<?php

use App\Actions\GenerateCourseSheetXlsx;
use App\Actions\GenerateMarksSheetXlsx;
use App\Actions\ImportAssessmentMarks;
use App\Actions\InvalidMarksSheet;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentImport;
use App\Models\AssessmentResult;
use App\Models\CbtTest;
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

/**
 * A department course with three approved students (Ada, Bola, Chi), two lecturer CAs
 * (CA 1 out of 20, CA 2 out of 10), and the assigned lecturer.
 */
function marksScenario(): array
{
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'semester' => 'first']);

    $lecturer = User::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'name' => 'Dr. Ada Eze']);
    $lecturer->roles()->attach(Role::firstOrCreate(['name' => 'Lecturer']));
    $course->assignLecturers([$lecturer->id]);

    $ca1 = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CA 1', 'max_score' => 20]);
    $ca2 = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CA 2', 'max_score' => 10]);

    $students = collect(['Ada Obi', 'Bola Ige', 'Chi Nwosu'])->map(function (string $name, int $i) use ($school, $department, $course, $session): CourseRegistration {
        $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L', 'name' => $name, 'matric_number' => 'CSC/1/00'.($i + 1)]);

        return CourseRegistration::factory()->approved()->create(['student_id' => $student->id, 'course_id' => $course->id, 'academic_session_id' => $session->id]);
    });

    return compact('school', 'department', 'course', 'session', 'lecturer', 'ca1', 'ca2', 'students');
}

/** Puts numbers (or text) into cells of the main sheet of a downloaded marks sheet. */
function fillMarks(string $path, array $cells, string $entry = 'xl/worksheets/sheet1.xml'): string
{
    $zip = new ZipArchive;
    $zip->open($path);
    $xml = $zip->getFromName($entry);

    foreach ($cells as $ref => $value) {
        $replacement = is_numeric($value)
            ? '<c r="'.$ref.'" s="$1"><v>'.$value.'</v></c>'
            : '<c r="'.$ref.'" s="$1" t="inlineStr"><is><t>'.htmlspecialchars((string) $value).'</t></is></c>';
        $xml = preg_replace('/<c r="'.$ref.'" s="(\d+)"\/>/', $replacement, $xml, 1, $count);
        expect($count)->toBe(1, "cell {$ref} should have been an empty cell");
    }

    $zip->addFromString($entry, $xml);
    $zip->close();

    return $path;
}

function replaceInSheet(string $path, string $search, string $replace, string $entry = 'xl/worksheets/sheet1.xml'): void
{
    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString($entry, str_replace($search, $replace, $zip->getFromName($entry)));
    $zip->close();
}

function downloadSheet(Course $course, User $user, string $type = 'test'): string
{
    return app(GenerateMarksSheetXlsx::class)->handle($course, $user, $type);
}

function uploadSheet(Course $course, User $user, string $path, string $type = 'test'): array
{
    return app(ImportAssessmentMarks::class)->handle($course, $user, $type, $path, 'ca-sheet.xlsx');
}

function importErrors(callable $attempt): array
{
    try {
        $attempt();
    } catch (InvalidMarksSheet $exception) {
        return $exception->errors;
    }

    return [];
}

it('imports filled-in marks against the right student, assessment, course, session and lecturer, with an audit trail', function () {
    ['course' => $course, 'session' => $session, 'lecturer' => $lecturer, 'ca1' => $ca1, 'ca2' => $ca2, 'students' => $students] = marksScenario();

    $path = fillMarks(downloadSheet($course, $lecturer), ['D10' => 18, 'E10' => 9, 'D11' => 12.5, 'D12' => 0]);
    $result = uploadSheet($course, $lecturer, $path);

    expect($result['imported'])->toBe(4)->and($result['changed'])->toBe(4);

    $score = fn (Assessment $a, int $i) => AssessmentResult::where('assessment_id', $a->id)->where('student_id', $students[$i]->student_id)->first();

    expect((float) $score($ca1, 0)->score)->toBe(18.0)
        ->and((float) $score($ca2, 0)->score)->toBe(9.0)
        ->and((float) $score($ca1, 1)->score)->toBe(12.5)
        ->and($score($ca2, 1))->toBeNull()                       // blank cell: nothing recorded
        ->and((float) $score($ca1, 2)->score)->toBe(0.0)
        ->and($score($ca1, 0)->course_id)->toBe($course->id)
        ->and($score($ca1, 0)->academic_session_id)->toBe($session->id)
        ->and($score($ca1, 0)->recorded_by)->toBe($lecturer->id)
        ->and($score($ca1, 0)->assessment->source)->toBe('lecturer')
        ->and($score($ca1, 0)->course_registration_id)->toBe($students[0]->id);

    $import = AssessmentImport::sole();

    expect($import->uploaded_by)->toBe($lecturer->id)->and($import->file_hash)->toBe(hash_file('sha256', $path))
        ->and($import->marks_imported)->toBe(4)->and($import->file_name)->toBe('ca-sheet.xlsx')
        ->and($score($ca1, 0)->assessment_import_id)->toBe($import->id)
        ->and($score($ca1, 0)->changes)->toHaveCount(1);
});

it('overwrites marks on a re-upload, keeps history, and leaves blank cells alone', function () {
    ['course' => $course, 'lecturer' => $lecturer, 'ca1' => $ca1, 'students' => $students] = marksScenario();

    uploadSheet($course, $lecturer, fillMarks(downloadSheet($course, $lecturer), ['D10' => 10, 'D11' => 11]));

    // the second download is pre-filled; correct one mark and leave the rest as they were
    $second = downloadSheet($course, $lecturer);
    $second = fillMarks($second, ['D12' => 15]);
    replaceInSheet($second, '<v>10</v>', '<v>14</v>');
    $result = uploadSheet($course, $lecturer, $second);

    $ada = AssessmentResult::where('assessment_id', $ca1->id)->where('student_id', $students[0]->student_id)->first();

    expect($result['changed'])->toBe(2)   // Ada 10 -> 14 and Chi's new 15; Bola's unchanged
        ->and((float) $ada->score)->toBe(14.0)
        ->and($ada->changes()->orderBy('id')->get()->map(fn ($c) => $c->old_score === null ? null : (float) $c->old_score)->all())->toBe([null, 10.0])
        ->and(AssessmentResult::where('assessment_id', $ca1->id)->count())->toBe(3);

    // uploading the same sheet again changes nothing
    expect(uploadSheet($course, $lecturer, downloadSheet($course, $lecturer))['changed'])->toBe(0)
        ->and(AssessmentResult::count())->toBe(3);
});

it('leaves CBT marks in the sheet read-only and untouched', function () {
    ['course' => $course, 'session' => $session, 'lecturer' => $lecturer, 'students' => $students] = marksScenario();
    $cbt = CbtTest::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'type' => 'test', 'title' => 'CBT Test 1']);
    $cbtAssessment = Assessment::create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CBT Test 1', 'max_score' => 30, 'cbt_test_id' => $cbt->id]);
    AssessmentResult::record($cbtAssessment, $students[0], 27);

    $path = downloadSheet($course, $lecturer);
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();

    expect($sheet)->toContain('CBT Test 1 (/30) [CBT]')->toContain('<v>27</v>');

    // tampering with the CBT column in the file is ignored: the official CBT score stays
    replaceInSheet($path, '<v>27</v>', '<v>5</v>');
    fillMarks($path, ['D10' => 16]);
    uploadSheet($course, $lecturer, $path);

    expect((float) AssessmentResult::where('assessment_id', $cbtAssessment->id)->sole()->score)->toBe(27.0);
});

it('rejects the whole file and imports nothing when any mark is invalid', function () {
    ['course' => $course, 'lecturer' => $lecturer] = marksScenario();

    $bad = fillMarks(downloadSheet($course, $lecturer), ['D10' => 15, 'D11' => 25, 'D12' => 'absent', 'E10' => -1]);
    $errors = importErrors(fn () => uploadSheet($course, $lecturer, $bad));

    expect($errors)->toHaveCount(3)
        ->and(implode(' ', $errors))->toContain('CA 1 (/20) must be between 0 and 20 (found 25)')
        ->toContain('"CA 1 (/20)" must be a number')
        ->toContain('CA 2 (/10) must be between 0 and 10 (found -1)')
        ->and(AssessmentResult::count())->toBe(0)->and(AssessmentImport::count())->toBe(0);
});

it('rejects a sheet whose rows no longer match the students it was made for', function () {
    ['course' => $course, 'lecturer' => $lecturer] = marksScenario();

    $swapped = downloadSheet($course, $lecturer);
    replaceInSheet($swapped, 'Ada Obi', 'Bola Ige'); // row 1 now says Bola, while the signed record says Ada
    fillMarks($swapped, ['D10' => 15]);

    expect(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $swapped))))->toContain('the student is not Ada Obi')
        ->and(AssessmentResult::count())->toBe(0);
});

it('rejects a sheet that was altered, renamed, not from the system, or not a spreadsheet', function () {
    ['course' => $course, 'lecturer' => $lecturer] = marksScenario();

    $forged = downloadSheet($course, $lecturer);
    $meta = new ZipArchive;
    $meta->open($forged);
    $xml = $meta->getFromName('xl/worksheets/sheet2.xml');
    $meta->addFromString('xl/worksheets/sheet2.xml', preg_replace('/(<t>student<\/t><\/is><\/c><c r="B\d+"[^>]*><is><t>)(\d+)/', '${1}99999', $xml, 1));
    $meta->close();

    $renamed = downloadSheet($course, $lecturer);
    replaceInSheet($renamed, 'CA 1 (/20)', 'CA 1 (/100)');

    $blankTemplate = app(GenerateCourseSheetXlsx::class)->ca(
        ['schoolName' => 'X', 'faculty' => 'F', 'department' => 'D', 'courseCode' => 'C', 'courseTitle' => 'T', 'lecturerName' => 'L', 'session' => 'S', 'semester' => 'First Semester', 'level' => '200 Level', 'showDepartment' => false, 'students' => collect([['name' => 'A', 'matric' => 'M', 'department' => 'D']])],
        2,
        null,
    );

    $notExcel = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
    file_put_contents($notExcel, 'this is not a spreadsheet');

    expect(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $forged))))->toContain('altered or was not made by the system')
        ->and(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $renamed))))->toContain('was renamed, moved or removed')
        ->and(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $blankTemplate))))->toContain('not a marks sheet from the system')
        ->and(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $notExcel))))->toContain('could not be read')
        ->and(AssessmentResult::count())->toBe(0);

    @unlink($notExcel);
});

it('rejects a sheet for another course, another semester, or one that has changed since download', function () {
    ['course' => $course, 'session' => $session, 'lecturer' => $lecturer, 'ca1' => $ca1, 'department' => $department, 'school' => $school, 'students' => $students] = marksScenario();

    $otherCourse = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $otherCourse->assignLecturers([$lecturer->id]);
    Assessment::factory()->create(['course_id' => $otherCourse->id, 'academic_session_id' => $session->id, 'title' => 'CA 1']);
    CourseRegistration::factory()->approved()->create(['student_id' => $students[0]->student_id, 'course_id' => $otherCourse->id, 'academic_session_id' => $session->id]);

    $forOther = fillMarks(downloadSheet($otherCourse, $lecturer), ['D10' => 10]);
    expect(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $forOther))))->toContain('different course');

    $mine = fillMarks(downloadSheet($course, $lecturer), ['D10' => 10]);

    $ca1->update(['max_score' => 15]);
    expect(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $mine))))->toContain('maximum for "CA 1" changed');
    $ca1->update(['max_score' => 20, 'status' => 'finalized']);
    expect(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $mine))))->toContain('finalized');
    $ca1->update(['status' => 'open']);

    CourseRegistration::where('id', $students[0]->id)->update(['status' => 'rejected']);
    expect(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $mine))))->toContain('no longer has an approved registration');
    CourseRegistration::where('id', $students[0]->id)->update(['status' => 'approved']);

    $session->update(['is_current' => false]);
    AcademicSession::factory()->create(['school_id' => $school->id, 'is_current' => true]); // a new semester starts
    expect(fn () => uploadSheet($course, $lecturer, $mine))->toThrow(AuthorizationException::class); // and last semester's lecturer assignment ended too

    expect(AssessmentResult::count())->toBe(0);
});

it('only lets an assigned lecturer download and upload CA marks', function () {
    ['course' => $course, 'school' => $school, 'department' => $department, 'lecturer' => $lecturer] = marksScenario();
    $stranger = User::factory()->create(['school_id' => $school->id, 'department_id' => $department->id]);
    $stranger->roles()->attach(Role::firstWhere('name', 'Lecturer'));

    $sheet = downloadSheet($course, $lecturer);

    expect(fn () => downloadSheet($course, $stranger))->toThrow(AuthorizationException::class)
        ->and(fn () => uploadSheet($course, $stranger, $sheet))->toThrow(AuthorizationException::class)
        ->and(AssessmentResult::count())->toBe(0);

    // a co-lecturer assigned to the same course can
    $course->assignLecturers([$lecturer->id, $stranger->id]);
    fillMarks($sheet, ['D10' => 8]);

    expect(uploadSheet($course, $stranger, $sheet)['imported'])->toBe(1);
});

it('lets the Exam Officer or the course\'s HOD record exam marks, but not a lecturer or another department\'s HOD', function () {
    ['course' => $course, 'session' => $session, 'school' => $school, 'department' => $department, 'lecturer' => $lecturer, 'students' => $students] = marksScenario();
    $exam = Assessment::factory()->exam()->create(['course_id' => $course->id, 'academic_session_id' => $session->id]);

    $make = function (string $role, ?Department $in) use ($school): User {
        $user = User::factory()->create(['school_id' => $school->id, 'department_id' => $in?->id]);
        $user->roles()->attach(Role::firstOrCreate(['name' => $role]));

        return $user;
    };
    $officer = $make('Exam Officer', null);
    $hod = $make('HOD', $department);
    $otherHod = $make('HOD', Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $department->faculty_id]));

    expect(fn () => downloadSheet($course, $lecturer, 'exam'))->toThrow(AuthorizationException::class)
        ->and(fn () => downloadSheet($course, $otherHod, 'exam'))->toThrow(AuthorizationException::class);

    $viaOfficer = fillMarks(downloadSheet($course, $officer, 'exam'), ['D10' => 60, 'D11' => 45]);
    expect(uploadSheet($course, $officer, $viaOfficer, 'exam')['imported'])->toBe(2);

    $viaHod = fillMarks(downloadSheet($course, $hod, 'exam'), ['D12' => 70]);
    uploadSheet($course, $hod, $viaHod, 'exam');

    expect(AssessmentResult::where('assessment_id', $exam->id)->count())->toBe(3)
        ->and(AssessmentResult::where('assessment_id', $exam->id)->where('recorded_by', $hod->id)->count())->toBe(1)
        ->and($exam->fresh()->type)->toBe('exam')
        // an Exam Officer is not the course's lecturer, so cannot use the CA route; and an exam sheet is not a CA sheet
        ->and(fn () => uploadSheet($course, $officer, $viaOfficer, 'test'))->toThrow(AuthorizationException::class)
        ->and(implode(' ', importErrors(fn () => uploadSheet($course, $lecturer, $viaOfficer, 'test'))))->toContain('different kind of assessment (exam)');
});

it('puts each mark on the right student even when two students share a matric number', function () {
    ['school' => $school, 'session' => $session, 'department' => $department, 'lecturer' => $lecturer] = marksScenario();
    $otherDepartment = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $department->faculty_id]);
    $elective = Course::factory()->schoolElective()->create(['school_id' => $school->id, 'level_code' => '200L']);
    $elective->assignLecturers([$lecturer->id]);
    $assessment = Assessment::factory()->create(['course_id' => $elective->id, 'academic_session_id' => $session->id, 'title' => 'CA 1']);

    $registrations = collect([[$department, 'Ada Obi'], [$otherDepartment, 'Bola Ige']])->map(function ($pair) use ($school, $elective, $session) {
        $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $pair[0]->id, 'level' => '200L', 'name' => $pair[1], 'matric_number' => 'SAME/001']);

        return CourseRegistration::factory()->approved()->create(['student_id' => $student->id, 'course_id' => $elective->id, 'academic_session_id' => $session->id]);
    });

    uploadSheet($elective, $lecturer, fillMarks(downloadSheet($elective, $lecturer), ['E10' => 11, 'E11' => 19]));

    $mark = fn (int $i) => (float) AssessmentResult::where('assessment_id', $assessment->id)->where('student_id', $registrations[$i]->student_id)->value('score');

    expect($mark(0))->toBe(11.0)->and($mark(1))->toBe(19.0);
});

it('needs assessments to exist first, and approved students', function () {
    ['course' => $course, 'lecturer' => $lecturer, 'school' => $school, 'department' => $department] = marksScenario();
    $empty = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $empty->assignLecturers([$lecturer->id]);

    expect(fn () => downloadSheet($empty, $lecturer))->toThrow(DomainException::class, 'Create the CA assessments');

    Assessment::factory()->create(['course_id' => $empty->id, 'academic_session_id' => AcademicSession::currentFor($school->id)->id, 'title' => 'CA 1']);

    expect(fn () => downloadSheet($empty, $lecturer))->toThrow(DomainException::class, 'No approved students');
});
