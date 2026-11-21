<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\ProgressionPath;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Adds ONE Diploma-only test school, "Brightwater Polytechnic", next to
 * whatever schools already exist (nothing else is touched), with the first
 * semester finished on every level and nothing about results set up, so the
 * school's result settings and compilation can be done by hand from scratch:
 *
 *  - levels D1-D3 (Diploma) and a Diploma progression path D1 → D2 → D3;
 *  - one Diploma faculty and department (Computer Science, COM) following it;
 *  - the 2026/2027 First Semester session, current; no other session;
 *  - 50 active students on each of D1, D2 and D3 (entered 2026/2027,
 *    2025/2026 and 2024/2025), with no opening balances;
 *  - every level's courses for both semesters; every student's first-semester
 *    list holds their level's core courses and one elective, submitted and
 *    approved by the Exam Officer;
 *  - one CBT exam per first-semester course, out of 100, taken by every
 *    registered student through the real CBT actions, then closed.
 *
 * No grading scheme, promotion rules or result policy; nothing compiled.
 * Everyone uses the password "password". Run it with:
 *   php artisan db:seed --class=BrightwaterPolytechnicSeeder
 */
class BrightwaterPolytechnicSeeder extends Seeder
{
    use SeedsDiplomaComputerScience;

    public const NAME = 'Brightwater Polytechnic';

    public const SLUG = 'brightwater-polytechnic';

    public const PASSWORD = 'password';

    public const STAFF_DOMAIN = 'brightwater.test';

    public const STUDENT_DOMAIN = 'students.brightwater.test';

    public const ACADEMIC_YEAR = '2026/2027';

    public const STUDENTS_PER_LEVEL = 50;

    /**
     * Code, name, order and entry year of the students on it.
     *
     * @var array<int, array{0: string, 1: string, 2: int, 3: int}>
     */
    private const LEVELS = [['D1', 'Diploma 1', 610, 2026], ['D2', 'Diploma 2', 620, 2025], ['D3', 'Diploma 3', 630, 2024]];

    /**
     * When the first-semester exams began: one course a day, D1 at 9:00, D2
     * at 11:00, D3 at 14:00.
     */
    private const EXAMS_FROM = '2026-11-09';

    /** @var array<int, string> */
    private const FIRST_NAMES = [
        'Adaobi', 'Bello', 'Chiamaka', 'Daniel', 'Ebere', 'Funke', 'Gbenga', 'Hadiza', 'Ifeanyi', 'Jide',
        'Kemi', 'Lawal', 'Maryam', 'Nkechi', 'Obinna', 'Precious', 'Rukayat', 'Segun', 'Temitope', 'Uchenna',
        'Victor', 'Wunmi', 'Yemi', 'Zara', 'Abdul', 'Blessing', 'Collins', 'Dorcas', 'Emmanuel', 'Folake',
    ];

    /** @var array<int, string> */
    private const LAST_NAMES = [
        'Adeyemi', 'Okonkwo', 'Ibrahim', 'Eze', 'Ogunleye', 'Musa', 'Nwachukwu', 'Bakare', 'Danladi', 'Okoro',
        'Afolabi', 'Yusuf', 'Ekpo', 'Olawale', 'Garba', 'Onyeka', 'Adebayo', 'Sani', 'Udoh', 'Chukwu',
        'Oladipo', 'Abubakar', 'Etim', 'Ajayi', 'Lawan', 'Nnaji', 'Ogbonna', 'Shehu', 'Akpan', 'Fashola',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('BrightwaterPolytechnicSeeder creates test data, so it will not run in production.');
        }

        if (School::query()->where('name', self::NAME)->orWhere('slug', self::SLUG)->exists()) {
            throw new RuntimeException('A school called "'.self::NAME.'" already exists; nothing was created.');
        }

        DB::transaction(function (): void {
            $school = School::create([
                'name' => self::NAME,
                'short_name' => 'BWP',
                'slug' => self::SLUG,
                'address' => '4 Lagoon Road, Calabar, Cross River, Nigeria',
                'email' => 'info@'.self::STAFF_DOMAIN,
                'phone' => '08039876543',
                'is_active' => true,
            ]);

            foreach (self::LEVELS as [$code, $name, $order]) {
                Level::create(['school_id' => $school->id, 'code' => $code, 'name' => $name, 'programme_type' => 'diploma', 'sort_order' => $order]);
            }

            $path = ProgressionPath::create(['school_id' => $school->id, 'name' => 'National Diploma (D1–D3)', 'programme_type' => 'diploma']);
            $path->setLevels(array_column(self::LEVELS, 0));

            $session = AcademicSession::create([
                'school_id' => $school->id,
                'name' => self::ACADEMIC_YEAR.' - First Semester',
                'academic_year' => self::ACADEMIC_YEAR,
                'semester' => 'first',
                'starts_on' => '2026-09-14',
                'ends_on' => '2027-01-29',
                'is_current' => true,
            ]);

            $examOfficer = $this->createStaff($school);

            $faculty = Faculty::create(['school_id' => $school->id, 'name' => 'School of Information and Communication Technology', 'programme_type' => 'diploma']);
            $department = Department::create([
                'school_id' => $school->id,
                'faculty_id' => $faculty->id,
                'name' => 'Computer Science',
                'code' => 'COM',
                'programme_type' => 'diploma',
                'progression_path_id' => $path->id,
            ]);

            $courses = $this->createCourses($school, $department);
            $students = $this->createStudents($school, $department);
            $this->registerCourses($students, $session, $courses, $examOfficer);

            foreach (array_column(self::LEVELS, 0) as $levelIndex => $levelCode) {
                foreach (array_values($courses[$levelCode]['first']) as $day => $course) {
                    $opens = CarbonImmutable::parse(self::EXAMS_FROM)->addDays($day)->setTime([9, 11, 14][$levelIndex], 0);
                    $this->runExam($course, $session, $examOfficer, $opens);
                }
            }
        });

        $this->command?->info(self::NAME.' is ready: Computer Science (Diploma), D1, D2 and D3, '.self::ACADEMIC_YEAR.' First Semester exams done, no result settings. Log in as admin@'.self::STAFF_DOMAIN.' (password "'.self::PASSWORD.'").');
    }

    /**
     * The Admin and the Exam Officer; returns the Exam Officer.
     */
    private function createStaff(School $school): User
    {
        $staff = array_map(fn (array $person): User => User::factory()->staff()->create([
            'school_id' => $school->id,
            'name' => $person[1],
            'gender' => $person[2],
            'email' => $person[3].'@'.self::STAFF_DOMAIN,
            'staff_id' => $person[4],
            'role' => $person[0],
            'password' => self::PASSWORD,
        ]), [
            [UserRole::Admin, 'Imaobong Essien', 'female', 'admin', 'BWP-ADM-001'],
            [UserRole::ExamOfficer, 'Effiong Archibong', 'male', 'examofficer', 'BWP-EXO-001'],
        ]);

        return $staff[1];
    }

    /**
     * STUDENTS_PER_LEVEL students on each level, matric numbers by entry
     * year (BWP/COM/26/001 on D1, .../25/... on D2, .../24/... on D3), each
     * with a different name. Each one's ability is spread over 30-94 and not
     * in matric order, so every level has strong and weak students.
     *
     * @return array<int, Student> in matric order
     */
    private function createStudents(School $school, Department $department): array
    {
        $students = [];
        $sequence = 0;

        foreach (self::LEVELS as [$levelCode, , , $entryYear]) {
            for ($position = 0; $position < self::STUDENTS_PER_LEVEL; $position++) {
                $number = $position + 1;
                $first = $sequence % count(self::FIRST_NAMES);
                $last = ($first + intdiv($sequence, count(self::FIRST_NAMES)) * 7) % count(self::LAST_NAMES);
                $sequence++;

                $student = Student::create([
                    'school_id' => $school->id,
                    'department_id' => $department->id,
                    'matric_number' => sprintf('BWP/COM/%02d/%03d', $entryYear % 100, $number),
                    'name' => self::FIRST_NAMES[$first].' '.self::LAST_NAMES[$last],
                    'email' => sprintf('com.%02d.%03d@%s', $entryYear % 100, $number, self::STUDENT_DOMAIN),
                    'password' => self::PASSWORD,
                    'level' => $levelCode,
                    'entry_level_code' => 'D1',
                    'entry_academic_year' => $entryYear.'/'.($entryYear + 1),
                    'academic_status' => Student::ACTIVE,
                ]);

                $this->abilities[$student->id] = 30 + ($position * 13 % self::STUDENTS_PER_LEVEL) * 1.3;
                $students[] = $student;
            }
        }

        usort($students, fn (Student $a, Student $b): int => strcmp($a->matric_number, $b->matric_number));

        return $students;
    }

    /**
     * Every student's first-semester list through the real workflow: their
     * level's core courses allocated, one of the two electives added (the
     * first for odd-numbered students, the second for even), submitted, and
     * approved by the Exam Officer.
     *
     * @param  array<int, Student>  $students
     * @param  array<string, array<string, array<string, Course>>>  $courses
     */
    private function registerCourses(array $students, AcademicSession $session, array $courses, User $examOfficer): void
    {
        foreach ($students as $index => $student) {
            $electives = array_values(array_filter($courses[$student->level]['first'], fn (Course $course): bool => $course->is_elective));

            $submission = CourseRegistrationSubmission::forStudent($student, $session);
            $submission->allocateCoreCourses();
            $submission->addCourse($electives[$index % 2]);
            $submission->submit();
            $submission->approve($examOfficer);
        }
    }
}
