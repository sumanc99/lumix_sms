<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Builds out the "Testing International" school (slug testing-international)
 * that was already created by hand in this dev database - adding levels,
 * a second (Diploma) faculty and department, academic sessions, courses and
 * students around the existing Admin, Exam Officer and student, so the
 * whole course-registration workflow can be walked through in the browser
 * for all three actors. Nothing existing is deleted or recreated: the
 * existing "science" faculty, "Computer Science" department, "100L" level,
 * the Admin/Exam Officer accounts and the one existing student are all
 * reused as-is.
 *
 * This is a one-off, targeted seeder for THIS specific school - unlike
 * LumixCollegeSeeder/CourseSeeder it does not touch any other school, and it
 * refuses to run if the school isn't found or already has a 400L level
 * (taken as a sign it already ran). Never runs in production.
 *
 * Run it with: php artisan db:seed --class=TestingInternationalSeeder
 */
class TestingInternationalSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public const SLUG = 'testing-international';

    public const STUDENT_DOMAIN = 'students.testinginternational.test';

    /** @var array<int, array{code: string, name: string, sort_order: int}> */
    private const NEW_LEVELS = [
        ['code' => '200L', 'name' => '200 level', 'programme_type' => 'degree', 'sort_order' => 2],
        ['code' => '300L', 'name' => '300 level', 'programme_type' => 'degree', 'sort_order' => 3],
        ['code' => '400L', 'name' => '400 level', 'programme_type' => 'degree', 'sort_order' => 4],
    ];

    /** @var array<int, string> */
    private const FIRST_NAMES = ['Grace', 'Daniel', 'Hannah', 'Victor', 'Esther', 'Peter', 'Ruth', 'Samuel', 'Joy', 'Isaac'];

    /** @var array<int, string> */
    private const LAST_NAMES = ['Adams', 'Bello', 'Carter', 'Diallo', 'Edwards', 'Franklin', 'Garba', 'Harris', 'Idris', 'Johnson'];

    /** @var array<string, string> */
    private const ENTRY_YEARS = ['100L' => '2026', '200L' => '2025', '300L' => '2024', '400L' => '2023'];

    private const STUDENTS_PER_LEVEL = 4;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('TestingInternationalSeeder creates test data, so it will not run in production.');
        }

        $school = School::query()->where('slug', self::SLUG)->first();

        if (! $school) {
            $this->command?->error('No school with slug "'.self::SLUG.'" was found - nothing to build on.');

            return;
        }

        if (Level::query()->where('school_id', $school->id)->where('code', '400L')->exists()) {
            $this->command?->warn('Testing International already has a 400L level - looks like this already ran. Nothing changed.');

            return;
        }

        $levelCodes = $this->addLevels($school);
        $csDepartment = Department::query()->where('school_id', $school->id)->where('code', 'CS')->firstOrFail();
        $busDepartment = $this->addBusinessFaculty($school);
        $session = $this->addSessions($school);

        $admin = User::query()->where('school_id', $school->id)->where('role', UserRole::Admin)->firstOrFail();
        $examOfficer = User::query()->where('school_id', $school->id)->where('role', UserRole::ExamOfficer)->firstOrFail();

        $departments = ['CS' => $csDepartment, 'BUS' => $busDepartment];
        $students = $this->addStudents($school, $departments, $levelCodes);

        (new CourseSeeder)->run($school);
        $this->makeSomeCoursesElective($school);

        $this->buildCourseLists($students, $session, $admin, $examOfficer);

        $this->report($school);
    }

    /**
     * @return array<int, string> every level code the school now has (100L + the new ones)
     */
    private function addLevels(School $school): array
    {
        foreach (self::NEW_LEVELS as $level) {
            Level::create($level + ['school_id' => $school->id]);
        }

        return Level::query()->where('school_id', $school->id)->orderBy('sort_order')->pluck('code')->all();
    }

    /**
     * A second faculty/department, Diploma this time, so the Degree/Diploma
     * split and faculty-shared electives both have something to show.
     */
    private function addBusinessFaculty(School $school): Department
    {
        $faculty = Faculty::create(['school_id' => $school->id, 'name' => 'Faculty of Business', 'programme_type' => 'diploma']);

        return Department::create([
            'school_id' => $school->id,
            'faculty_id' => $faculty->id,
            'name' => 'Business Administration',
            'code' => 'BUS',
            'programme_type' => 'diploma',
        ]);
    }

    /**
     * Two past semesters, the current first semester and its second-semester
     * sibling (linked by academic_year) - scoped to this one school only.
     */
    private function addSessions(School $school): AcademicSession
    {
        $sessions = [
            ['name' => '2024/2025 - First Semester', 'academic_year' => '2024/2025', 'semester' => 'first', 'starts_on' => '2024-09-16', 'ends_on' => '2025-01-31', 'is_current' => false],
            ['name' => '2024/2025 - Second Semester', 'academic_year' => '2024/2025', 'semester' => 'second', 'starts_on' => '2025-02-17', 'ends_on' => '2025-06-30', 'is_current' => false],
            ['name' => '2025/2026 - First Semester', 'academic_year' => '2025/2026', 'semester' => 'first', 'starts_on' => '2025-09-15', 'ends_on' => '2026-01-30', 'is_current' => true],
            ['name' => '2025/2026 - Second Semester', 'academic_year' => '2025/2026', 'semester' => 'second', 'starts_on' => '2026-02-16', 'ends_on' => '2026-06-30', 'is_current' => false],
        ];

        foreach ($sessions as $session) {
            AcademicSession::create($session + ['school_id' => $school->id]);
        }

        return AcademicSession::currentFor($school->id);
    }

    /**
     * 4 students per department per level - the existing student keeps their
     * place in the CS/100L group (counted as student 1 of that group).
     *
     * @param  array<string, Department>  $departments
     * @param  array<int, string>  $levelCodes
     * @return Collection<string, EloquentCollection<int, Student>> keyed "CS|200L", students in matric order
     */
    private function addStudents(School $school, array $departments, array $levelCodes): Collection
    {
        $existing = Student::query()->where('school_id', $school->id)->first();
        $counter = 0;
        $groups = collect();

        foreach ($departments as $code => $department) {
            foreach ($levelCodes as $levelCode) {
                $group = new EloquentCollection;

                if ($code === 'CS' && $levelCode === '100L' && $existing) {
                    $group->push($existing);
                }

                for ($seq = $group->count() + 1; $seq <= self::STUDENTS_PER_LEVEL; $seq++) {
                    $name = self::FIRST_NAMES[$counter % count(self::FIRST_NAMES)].' '.self::LAST_NAMES[($counter * 3 + 1) % count(self::LAST_NAMES)];
                    $counter++;

                    $group->push(Student::factory()->create([
                        'school_id' => $school->id,
                        'department_id' => $department->id,
                        'name' => $name,
                        'matric_number' => sprintf('%s/%s/%03d', $code, self::ENTRY_YEARS[$levelCode], $seq),
                        'email' => sprintf('%s.%s.%02d@%s', strtolower($code), strtolower($levelCode), $seq, self::STUDENT_DOMAIN),
                        'level' => $levelCode,
                    ]));
                }

                $groups->put("{$code}|{$levelCode}", $group);
            }
        }

        return $groups;
    }

    /**
     * CourseSeeder makes every department course compulsory; the last
     * course of each department's 100-300 levels becomes an elective too.
     */
    private function makeSomeCoursesElective(School $school): void
    {
        Course::query()
            ->where('school_id', $school->id)
            ->whereNotNull('department_id')
            ->whereIn('level_code', ['100L', '200L', '300L'])
            ->where('code', 'like', '%04')
            ->update(['is_elective' => true]);
    }

    /**
     * Builds every student's course list through the real registration
     * workflow. The first semester is always approved; the second is
     * deliberately a different state per student (student 1: approved by
     * the Admin, student 2: left in draft, student 3: submitted and
     * awaiting review, student 4: rejected with a reason), so the
     * two-semester screens, Course Approvals and bulk approve/allocate all
     * have real work to show across both departments and every level.
     *
     * @param  Collection<string, EloquentCollection<int, Student>>  $students
     */
    private function buildCourseLists(Collection $students, AcademicSession $firstSemester, User $admin, User $examOfficer): void
    {
        $secondSemester = $firstSemester->siblingSemester();

        foreach ($students as $key => $group) {
            [, $levelCode] = explode('|', $key);

            foreach ($group->values() as $index => $student) {
                $seq = $index + 1;

                $first = $this->buildSemesterList($student, $firstSemester, $levelCode, $seq);
                $first->submit();
                $first->approve($admin);

                if (! $secondSemester) {
                    continue;
                }

                $second = $this->buildSemesterList($student, $secondSemester, $levelCode, $seq);

                if ($seq === 2) {
                    continue; // left in draft
                }

                $second->submit();

                if ($seq === 1) {
                    $second->approve($examOfficer);
                } elseif ($seq === 4) {
                    $second->reject($examOfficer, 'Your list is missing a required departmental elective. Please review and resubmit.');
                }
                // seq === 3 is left submitted, awaiting review
            }
        }
    }

    private function buildSemesterList(Student $student, AcademicSession $session, string $levelCode, int $seq): CourseRegistrationSubmission
    {
        $submission = CourseRegistrationSubmission::forStudent($student, $session);
        $submission->allocateCoreCourses();

        if (in_array($seq, [1, 3], true) && in_array($levelCode, ['200L', '300L', '400L'], true)) {
            $this->addOwnLevelElective($submission, $seq === 3);
        }

        if ($levelCode === '200L' && $seq === 1) {
            $this->addCarryOver($submission, '100L');
        } elseif ($levelCode === '300L' && $seq === 3) {
            $this->addCarryOver($submission, '200L');
        }

        return $submission;
    }

    /**
     * An elective of the student's own level that is not a department
     * course (faculty-shared); the first of them, or the last, so both get used.
     */
    private function addOwnLevelElective(CourseRegistrationSubmission $submission, bool $last): void
    {
        $candidates = $submission->eligibleCourses()
            ->where('is_elective', true)
            ->where('level_code', $submission->student->level)
            ->whereNull('department_id')
            ->get();

        $course = $last ? $candidates->last() : $candidates->first();

        if ($course) {
            $submission->addCourse($course);
        }
    }

    private function addCarryOver(CourseRegistrationSubmission $submission, string $lowerLevel): void
    {
        $course = $submission->eligibleCourses()
            ->where('department_id', $submission->student->department_id)
            ->where('level_code', $lowerLevel)
            ->where('is_elective', false)
            ->first();

        if ($course) {
            $submission->addCourse($course);
        }
    }

    private function report(School $school): void
    {
        if (! $this->command) {
            return;
        }

        $this->command->info("Built out {$school->name}. New accounts use the password \"".self::PASSWORD.'". Existing Admin/Exam Officer/student accounts keep their own passwords.');
        $this->command->table(['Group', 'Levels', 'Note'], [
            ['CS (Computer Science, Degree)', '100L-400L', 'Existing student kept as CS/100L student 1'],
            ['BUS (Business Administration, Diploma)', '100L-400L', 'Brand new'],
        ]);
    }
}
