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
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\LevelSeeder;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * A department course with three approved students (Ada, Bola, Chi), two
 * manually-recorded CAs (CA 1 out of 20, CA 2 out of 10), and the Exam
 * Officer who records them.
 */
function marksScenario(): array
{
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'semester' => 'first']);

    $officer = User::factory()->create(['school_id' => $school->id, 'name' => 'Dr. Ada Eze', 'role' => UserRole::ExamOfficer]);

    $ca1 = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CA 1', 'max_score' => 20]);
    $ca2 = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CA 2', 'max_score' => 10]);

    $students = collect(['Ada Obi', 'Bola Ige', 'Chi Nwosu'])->map(function (string $name, int $i) use ($school, $department, $course, $session): CourseRegistration {
        $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L', 'name' => $name, 'matric_number' => 'CSC/1/00'.($i + 1)]);

        return CourseRegistration::factory()->approved()->create(['student_id' => $student->id, 'course_id' => $course->id, 'academic_session_id' => $session->id]);
    });

    return compact('school', 'department', 'course', 'session', 'officer', 'ca1', 'ca2', 'students');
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

it('imports filled-in marks against the right student, assessment, course, session and recorder, with an audit trail', function () {
    ['course' => $course, 'session' => $session, 'officer' => $officer, 'ca1' => $ca1, 'ca2' => $ca2, 'students' => $students] = marksScenario();

    $path = fillMarks(downloadSheet($course, $officer), ['D10' => 18, 'E10' => 9, 'D11' => 12.5, 'D12' => 0]);
    $result = uploadSheet($course, $officer, $path);

    expect($result['imported'])->toBe(4)->and($result['changed'])->toBe(4);

    $score = fn (Assessment $a, int $i) => AssessmentResult::where('assessment_id', $a->id)->where('student_id', $students[$i]->student_id)->first();

    expect((float) $score($ca1, 0)->score)->toBe(18.0)
        ->and((float) $score($ca2, 0)->score)->toBe(9.0)
        ->and((float) $score($ca1, 1)->score)->toBe(12.5)
        ->and($score($ca2, 1))->toBeNull()                       // blank cell: nothing recorded
        ->and((float) $score($ca1, 2)->score)->toBe(0.0)
        ->and($score($ca1, 0)->course_id)->toBe($course->id)
        ->and($score($ca1, 0)->academic_session_id)->toBe($session->id)
        ->and($score($ca1, 0)->recorded_by)->toBe($officer->id)
        ->and($score($ca1, 0)->assessment->source)->toBe('manual')
        ->and($score($ca1, 0)->course_registration_id)->toBe($students[0]->id);

    $import = AssessmentImport::sole();

    expect($import->uploaded_by)->toBe($officer->id)->and($import->file_hash)->toBe(hash_file('sha256', $path))
        ->and($import->marks_imported)->toBe(4)->and($import->file_name)->toBe('ca-sheet.xlsx')
        ->and($score($ca1, 0)->assessment_import_id)->toBe($import->id)
        ->and($score($ca1, 0)->changes)->toHaveCount(1);
});

it('overwrites marks on a re-upload, keeps history, and leaves blank cells alone', function () {
    ['course' => $course, 'officer' => $officer, 'ca1' => $ca1, 'students' => $students] = marksScenario();

    uploadSheet($course, $officer, fillMarks(downloadSheet($course, $officer), ['D10' => 10, 'D11' => 11]));

    // the second download is pre-filled; correct one mark and leave the rest as they were
    $second = downloadSheet($course, $officer);
    $second = fillMarks($second, ['D12' => 15]);
    replaceInSheet($second, '<v>10</v>', '<v>14</v>');
    $result = uploadSheet($course, $officer, $second);

    $ada = AssessmentResult::where('assessment_id', $ca1->id)->where('student_id', $students[0]->student_id)->first();

    expect($result['changed'])->toBe(2)   // Ada 10 -> 14 and Chi's new 15; Bola's unchanged
        ->and((float) $ada->score)->toBe(14.0)
        ->and($ada->changes()->orderBy('id')->get()->map(fn ($c) => $c->old_score === null ? null : (float) $c->old_score)->all())->toBe([null, 10.0])
        ->and(AssessmentResult::where('assessment_id', $ca1->id)->count())->toBe(3);

    // uploading the same sheet again changes nothing
    expect(uploadSheet($course, $officer, downloadSheet($course, $officer))['changed'])->toBe(0)
        ->and(AssessmentResult::count())->toBe(3);
});

it('leaves CBT marks in the sheet read-only and untouched', function () {
    ['course' => $course, 'session' => $session, 'officer' => $officer, 'students' => $students] = marksScenario();
    $cbt = CbtTest::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'type' => 'test', 'title' => 'CBT Test 1']);
    $cbtAssessment = Assessment::create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CBT Test 1', 'max_score' => 30, 'cbt_test_id' => $cbt->id]);
    AssessmentResult::record($cbtAssessment, $students[0], 27);

    $path = downloadSheet($course, $officer);
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();

    expect($sheet)->toContain('CBT Test 1 (/30) [CBT]')->toContain('<v>27</v>');

    // tampering with the CBT column in the file is ignored: the official CBT score stays
    replaceInSheet($path, '<v>27</v>', '<v>5</v>');
    fillMarks($path, ['D10' => 16]);
    uploadSheet($course, $officer, $path);

    expect((float) AssessmentResult::where('assessment_id', $cbtAssessment->id)->sole()->score)->toBe(27.0);
});

it('rejects the whole file and imports nothing when any mark is invalid', function () {
    ['course' => $course, 'officer' => $officer] = marksScenario();

    $bad = fillMarks(downloadSheet($course, $officer), ['D10' => 15, 'D11' => 25, 'D12' => 'absent', 'E10' => -1]);
    $errors = importErrors(fn () => uploadSheet($course, $officer, $bad));

    expect($errors)->toHaveCount(3)
        ->and(implode(' ', $errors))->toContain('CA 1 (/20) must be between 0 and 20 (found 25)')
        ->toContain('"CA 1 (/20)" must be a number')
        ->toContain('CA 2 (/10) must be between 0 and 10 (found -1)')
        ->and(AssessmentResult::count())->toBe(0)->and(AssessmentImport::count())->toBe(0);
});

it('rejects a sheet whose rows no longer match the students it was made for', function () {
    ['course' => $course, 'officer' => $officer] = marksScenario();

    $swapped = downloadSheet($course, $officer);
    replaceInSheet($swapped, 'Ada Obi', 'Bola Ige'); // row 1 now says Bola, while the signed record says Ada
    fillMarks($swapped, ['D10' => 15]);

    expect(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $swapped))))->toContain('the student is not Ada Obi')
        ->and(AssessmentResult::count())->toBe(0);
});

it('accepts a sheet re-saved by a spreadsheet program that padded the hidden rows with empty cells', function () {
    ['course' => $course, 'officer' => $officer, 'ca1' => $ca1] = marksScenario();
    $path = downloadSheet($course, $officer);

    // what LibreOffice does on save: every row gets empty cells up to the widest one
    $zip = new ZipArchive;
    $zip->open($path);
    $entry = 'xl/worksheets/sheet2.xml';
    $zip->addFromString($entry, preg_replace_callback(
        '#<row r="(\d+)"([^>]*)>(.*?)</row>#s',
        fn (array $row): string => "<row r=\"{$row[1]}\"{$row[2]}>{$row[3]}<c r=\"H{$row[1]}\" t=\"inlineStr\"><is><t></t></is></c></row>",
        $zip->getFromName($entry),
    ));
    $zip->close();

    expect(uploadSheet($course, $officer, $path)['imported'])->toBe(0)
        ->and($ca1->results()->count())->toBe(0);
});

it('rejects a sheet that was altered, renamed, not from the system, or not a spreadsheet', function () {
    ['course' => $course, 'officer' => $officer] = marksScenario();

    $forged = downloadSheet($course, $officer);
    $meta = new ZipArchive;
    $meta->open($forged);
    $xml = $meta->getFromName('xl/worksheets/sheet2.xml');
    $meta->addFromString('xl/worksheets/sheet2.xml', preg_replace('/(<t>student<\/t><\/is><\/c><c r="B\d+"[^>]*><is><t>)(\d+)/', '${1}99999', $xml, 1));
    $meta->close();

    $renamed = downloadSheet($course, $officer);
    replaceInSheet($renamed, 'CA 1 (/20)', 'CA 1 (/100)');

    $blankTemplate = app(GenerateCourseSheetXlsx::class)->ca(
        ['schoolName' => 'X', 'faculty' => 'F', 'department' => 'D', 'courseCode' => 'C', 'courseTitle' => 'T', 'preparedByName' => 'L', 'session' => 'S', 'semester' => 'First Semester', 'level' => '200 Level', 'showDepartment' => false, 'students' => collect([['name' => 'A', 'matric' => 'M', 'department' => 'D']])],
        2,
        null,
    );

    $notExcel = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
    file_put_contents($notExcel, 'this is not a spreadsheet');

    expect(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $forged))))->toContain('altered or was not made by the system')
        ->and(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $renamed))))->toContain('was renamed, moved or removed')
        ->and(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $blankTemplate))))->toContain('not a marks sheet from the system')
        ->and(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $notExcel))))->toContain('could not be read')
        ->and(AssessmentResult::count())->toBe(0);

    @unlink($notExcel);
});

it('rejects a sheet for another course, another semester, or one that has changed since download', function () {
    ['course' => $course, 'session' => $session, 'officer' => $officer, 'ca1' => $ca1, 'department' => $department, 'school' => $school, 'students' => $students] = marksScenario();

    $otherCourse = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    Assessment::factory()->create(['course_id' => $otherCourse->id, 'academic_session_id' => $session->id, 'title' => 'CA 1']);
    CourseRegistration::factory()->approved()->create(['student_id' => $students[0]->student_id, 'course_id' => $otherCourse->id, 'academic_session_id' => $session->id]);

    $forOther = fillMarks(downloadSheet($otherCourse, $officer), ['D10' => 10]);
    expect(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $forOther))))->toContain('different course');

    $mine = fillMarks(downloadSheet($course, $officer), ['D10' => 10]);

    $ca1->update(['max_score' => 15]);
    expect(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $mine))))->toContain('maximum for "CA 1" changed');
    $ca1->update(['max_score' => 20, 'status' => 'finalized']);
    expect(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $mine))))->toContain('finalized');
    $ca1->update(['status' => 'open']);

    CourseRegistration::where('id', $students[0]->id)->update(['status' => 'rejected']);
    expect(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $mine))))->toContain('no longer has an approved registration');
    CourseRegistration::where('id', $students[0]->id)->update(['status' => 'approved']);

    $session->update(['is_current' => false]);
    AcademicSession::factory()->create(['school_id' => $school->id, 'is_current' => true]); // a new semester starts
    expect(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $mine))))->toContain('different semester');

    expect(AssessmentResult::count())->toBe(0);
});

it('only lets the Admin or Exam Officer of the course\'s school download and upload marks', function () {
    ['course' => $course, 'school' => $school, 'officer' => $officer] = marksScenario();
    $foreignOfficer = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::ExamOfficer]);

    $sheet = downloadSheet($course, $officer);

    expect(fn () => downloadSheet($course, $foreignOfficer))->toThrow(AuthorizationException::class)
        ->and(fn () => uploadSheet($course, $foreignOfficer, $sheet))->toThrow(AuthorizationException::class)
        ->and(AssessmentResult::count())->toBe(0);

    // the School Admin may record marks too
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin]);
    fillMarks($sheet, ['D10' => 8]);

    expect(uploadSheet($course, $admin, $sheet)['imported'])->toBe(1);
});

it('records exam marks the same way as CA marks: the Admin or Exam Officer of the course\'s school', function () {
    ['course' => $course, 'session' => $session, 'officer' => $officer] = marksScenario();
    $exam = Assessment::factory()->exam()->create(['course_id' => $course->id, 'academic_session_id' => $session->id]);
    $foreignOfficer = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::ExamOfficer]);

    expect(fn () => downloadSheet($course, $foreignOfficer, 'exam'))->toThrow(AuthorizationException::class);

    $viaOfficer = fillMarks(downloadSheet($course, $officer, 'exam'), ['D10' => 60, 'D11' => 45]);
    expect(uploadSheet($course, $officer, $viaOfficer, 'exam')['imported'])->toBe(2);

    expect(AssessmentResult::where('assessment_id', $exam->id)->count())->toBe(2)
        ->and(AssessmentResult::where('assessment_id', $exam->id)->where('recorded_by', $officer->id)->count())->toBe(2)
        ->and($exam->fresh()->type)->toBe('exam')
        // an exam sheet is not a CA sheet
        ->and(implode(' ', importErrors(fn () => uploadSheet($course, $officer, $viaOfficer, 'test'))))->toContain('different kind of assessment (exam)');
});

it('puts each mark on the right student even when two students share a matric number', function () {
    ['school' => $school, 'session' => $session, 'department' => $department, 'officer' => $officer] = marksScenario();
    $otherDepartment = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $department->faculty_id]);
    $elective = Course::factory()->facultyElective($department->faculty)->create(['school_id' => $school->id, 'level_code' => '200L']);
    $assessment = Assessment::factory()->create(['course_id' => $elective->id, 'academic_session_id' => $session->id, 'title' => 'CA 1']);

    $registrations = collect([[$department, 'Ada Obi'], [$otherDepartment, 'Bola Ige']])->map(function ($pair) use ($school, $elective, $session) {
        $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $pair[0]->id, 'level' => '200L', 'name' => $pair[1], 'matric_number' => 'SAME/001']);

        return CourseRegistration::factory()->approved()->create(['student_id' => $student->id, 'course_id' => $elective->id, 'academic_session_id' => $session->id]);
    });

    uploadSheet($elective, $officer, fillMarks(downloadSheet($elective, $officer), ['E10' => 11, 'E11' => 19]));

    $mark = fn (int $i) => (float) AssessmentResult::where('assessment_id', $assessment->id)->where('student_id', $registrations[$i]->student_id)->value('score');

    expect($mark(0))->toBe(11.0)->and($mark(1))->toBe(19.0);
});

it('needs assessments to exist first, and approved students', function () {
    ['course' => $course, 'officer' => $officer, 'school' => $school, 'department' => $department] = marksScenario();
    $empty = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);

    expect(fn () => downloadSheet($empty, $officer))->toThrow(DomainException::class, 'Create the CA assessments');

    Assessment::factory()->create(['course_id' => $empty->id, 'academic_session_id' => AcademicSession::currentFor($school->id)->id, 'title' => 'CA 1']);

    expect(fn () => downloadSheet($empty, $officer))->toThrow(DomainException::class, 'No approved students');
});
