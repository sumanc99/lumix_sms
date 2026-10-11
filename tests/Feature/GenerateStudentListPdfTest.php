<?php

use App\Actions\GenerateStudentListPdf;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use Database\Seeders\LevelSeeder;
use Illuminate\Support\Facades\Storage;

function studentListSetup(array $schoolAttributes = []): array
{
    $school = School::factory()->create($schoolAttributes + ['name' => 'Crestwood University']);
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree']);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id, 'name' => 'Computer Science', 'programme_type' => 'degree']);

    return compact('school', 'department');
}

it('builds a real PDF for the given students', function () {
    ['school' => $school, 'department' => $department] = studentListSetup();
    Student::factory()->count(3)->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L']);

    $pdf = app(GenerateStudentListPdf::class)->handle(Student::query(), $department, '200 Level');

    expect($pdf->output())->toStartWith('%PDF');
});

it('lists the students alphabetically with S/N and matric number, under the school name and department and level heading', function () {
    ['school' => $school, 'department' => $department] = studentListSetup();
    $mk = fn (string $name, string $matric) => Student::factory()->create([
        'school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L', 'name' => $name, 'matric_number' => $matric,
    ]);
    $mk('Zainab Bello', 'CSC/2/002');
    $mk('Ada Obi', 'CSC/2/001');

    $data = app(GenerateStudentListPdf::class)->viewData(Student::query(), $department, '200 Level');
    $html = view('pdf.student-list', $data)->render();

    expect($data['students']->pluck('name')->all())->toBe(['Ada Obi', 'Zainab Bello'])
        ->and($html)->toContain('Crestwood University')
        ->and($html)->toContain('Department of Computer Science')
        ->and($html)->toContain('200 Level Student List')
        ->and($html)->toContain('S/N')->toContain('Student Name')->toContain('Matric Number')
        ->and($html)->toContain('CSC/2/001')->toContain('CSC/2/002')
        ->and(strpos($html, 'Ada Obi'))->toBeLessThan(strpos($html, 'Zainab Bello'));
});

it('takes the school name and logo from the school record and embeds the logo', function () {
    Storage::fake('public');
    Storage::disk('public')->put('school-logos/logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    ['department' => $department] = studentListSetup(['name' => 'Lakeside College', 'logo_path' => 'school-logos/logo.png']);

    $data = app(GenerateStudentListPdf::class)->viewData(Student::query(), $department, '100 Level');

    expect($data['schoolName'])->toBe('Lakeside College')
        ->and($data['logo'])->toStartWith('data:image/png;base64,')
        ->and(view('pdf.student-list', $data)->render())->toContain('<img src="data:image/png;base64,');
});

it('still produces a PDF when the school has no logo or its file is missing', function () {
    Storage::fake('public');

    foreach ([null, 'school-logos/missing.png'] as $path) {
        ['department' => $department] = studentListSetup(['logo_path' => $path]);

        $generator = app(GenerateStudentListPdf::class);

        expect($generator->viewData(Student::query(), $department, '100 Level')['logo'])->toBeNull()
            ->and($generator->handle(Student::query(), $department, '100 Level')->output())->toStartWith('%PDF');
    }
});

it('only prints the students it is given, so a scoped query cannot be widened', function () {
    ['school' => $school, 'department' => $department] = studentListSetup();
    $other = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $department->faculty_id]);
    $mine = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L']);
    Student::factory()->create(['school_id' => $school->id, 'department_id' => $other->id, 'level' => '200L']);
    Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '300L']);

    $scoped = Student::query()->where('department_id', $department->id)->where('level', '200L');

    expect(app(GenerateStudentListPdf::class)->viewData($scoped, $department, '200 Level')['students']->pluck('id')->all())->toBe([$mine->id]);
});

it('names the file after the department and level', function () {
    ['department' => $department] = studentListSetup();

    expect(GenerateStudentListPdf::fileName($department, '200 Level'))->toBe('student-list-computer-science-degree-200-level.pdf');
});
