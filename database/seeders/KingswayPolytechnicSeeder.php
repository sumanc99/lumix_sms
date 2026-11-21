<?php

namespace Database\Seeders;

use App\Actions\Results\ActivateResultPolicyVersion;
use App\Actions\Results\CreateResultPolicyFromTemplate;
use App\Actions\Results\GradingSchemeTemplates;
use App\Actions\Results\ImportOpeningBalances;
use App\Actions\Results\SaveGradingScheme;
use App\Actions\Results\SavePromotionRuleSet;
use App\Actions\Results\SaveResultPolicyVersion;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\ProgressionPath;
use App\Models\ResultPolicy;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Adds ONE Diploma-only test school, "Kingsway Polytechnic", next to whatever
 * schools already exist (nothing else is touched), with the whole 2025/2026
 * year ready to compile on every level, for trying promotion on a full path:
 *
 *  - levels D1-D3 (Diploma) and a Diploma progression path D1 → D2 → D3;
 *  - one Diploma faculty and department (Computer Science, COM) following it;
 *  - the 2025/2026 First and Second Semester sessions, and the 2026/2027
 *    First Semester, current, so finalizing 2025/2026 promotes at once;
 *  - 20 active students on each of D1, D2 and D3 (entered 2025/2026,
 *    2024/2025 and 2023/2024); D2 and D3 students bring opening balances
 *    (imported through the template), and each level's three weakest
 *    students owe two courses of the level below;
 *  - 5 core courses and 2 electives per level and semester; every student's
 *    list holds their level's core courses, one elective and their owed
 *    course of that semester as a carryover, submitted and approved;
 *  - one CBT exam per course and semester, out of 100, taken by every
 *    registered student through the real CBT actions, then closed;
 *  - the Diploma result policy: the 5-point grading scheme from its template
 *    and promotion rules with no withdrawal (Promote at CGPA 1.00, otherwise
 *    Probation), confirmed and active from 2025/2026. On D3, the final
 *    level, Promote graduates and Probation keeps the student on D3.
 *
 * Nothing is compiled and no one is promoted. Everyone uses the password
 * "password". Run it with:
 *   php artisan db:seed --class=KingswayPolytechnicSeeder
 */
class KingswayPolytechnicSeeder extends Seeder
{
    use SeedsDiplomaComputerScience;

    public const NAME = 'Kingsway Polytechnic';

    public const SLUG = 'kingsway-polytechnic';

    public const PASSWORD = 'password';

    public const STAFF_DOMAIN = 'kingsway.test';

    public const STUDENT_DOMAIN = 'students.kingsway.test';

    public const ACADEMIC_YEAR = '2025/2026';

    public const STUDENTS_PER_LEVEL = 20;

    /**
     * Code, name, order and entry year of the students on it.
     *
     * @var array<int, array{0: string, 1: string, 2: int, 3: int}>
     */
    private const LEVELS = [['D1', 'Diploma 1', 610, 2025], ['D2', 'Diploma 2', 620, 2024], ['D3', 'Diploma 3', 630, 2023]];

    /**
     * When each semester's exams began: one course a day, D1 at 9:00, D2 at
     * 11:00, D3 at 14:00.
     *
     * @var array<string, string>
     */
    private const EXAMS_FROM = ['first' => '2026-01-12', 'second' => '2026-06-08'];

    /**
     * What the weakest students of a level failed on the level below and
     * still owe (a first- and a second-semester course, so one carryover
     * each semester), at grade point 0.
     *
     * @var array<string, array<int, string>>
     */
    private const OWED = ['D2' => ['COM111', 'COM121'], 'D3' => ['COM211', 'COM221']];

    /** @var array<int, string> */
    private const NAMES = [
        'Adaeze Nwankwo', 'Babajide Ogunbiyi', 'Chinedu Okafor', 'Damilola Adeyemi', 'Emeka Obi',
        'Fatima Abubakar', 'Godwin Etim', 'Halima Usman', 'Ikenna Eze', 'Jumoke Bankole',
        'Kabiru Musa', 'Ladi Gambo', 'Michael Okon', 'Ngozi Chukwu', 'Olamide Fashola',
        'Patience Akpan', 'Rasheed Lawal', 'Sade Ogundipe', 'Tochukwu Anozie', 'Uche Madu',
        'Victoria Ekong', 'Wale Adebanjo', 'Yakubu Bala', 'Zainab Yusuf', 'Ahmed Sule',
        'Bimbo Olatunde', 'Chioma Ugwu', 'David Effiong', 'Esther Ojo', 'Femi Akinola',
        'Grace Ibe', 'Hassan Danjuma', 'Ifeoma Nnaji', 'Joseph Udo', 'Khadija Aliyu',
        'Lukman Ayinde', 'Mercy Inyang', 'Nnamdi Onyeka', 'Omolara Bakare', 'Peter Agbo',
        'Queen Essien', 'Rilwan Salami', 'Stella Okoye', 'Taiwo Alabi', 'Umar Faruk',
        'Vivian Okeke', 'Wasiu Raji', 'Yetunde Coker', 'Zubairu Haruna', 'Amaka Obiora',
        'Bassey Edet', 'Chika Nwosu', 'Dauda Garba', 'Ebun Adekunle', 'Friday Ukpong',
        'Gloria Eze', 'Hauwa Ibrahim', 'Idris Bello', 'Janet Udoh', 'Kelechi Opara',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('KingswayPolytechnicSeeder creates test data, so it will not run in production.');
        }

        if (School::query()->where('name', self::NAME)->orWhere('slug', self::SLUG)->exists()) {
            throw new RuntimeException('A school called "'.self::NAME.'" already exists; nothing was created.');
        }

        DB::transaction(function (): void {
            $school = School::create([
                'name' => self::NAME,
                'short_name' => 'KWP',
                'slug' => self::SLUG,
                'address' => '12 Polytechnic Road, Ikot Ekpene, Akwa Ibom, Nigeria',
                'email' => 'info@'.self::STAFF_DOMAIN,
                'phone' => '08031234567',
                'is_active' => true,
            ]);

            foreach (self::LEVELS as [$code, $name, $order]) {
                Level::create(['school_id' => $school->id, 'code' => $code, 'name' => $name, 'programme_type' => 'diploma', 'sort_order' => $order]);
            }

            $path = ProgressionPath::create(['school_id' => $school->id, 'name' => 'National Diploma (D1–D3)', 'programme_type' => 'diploma']);
            $path->setLevels(array_column(self::LEVELS, 0));

            $sessions = [
                'first' => AcademicSession::create(['school_id' => $school->id, 'name' => self::ACADEMIC_YEAR.' - First Semester', 'academic_year' => self::ACADEMIC_YEAR, 'semester' => 'first', 'starts_on' => '2025-09-15', 'ends_on' => '2026-01-30', 'is_current' => false]),
                'second' => AcademicSession::create(['school_id' => $school->id, 'name' => self::ACADEMIC_YEAR.' - Second Semester', 'academic_year' => self::ACADEMIC_YEAR, 'semester' => 'second', 'starts_on' => '2026-02-16', 'ends_on' => '2026-06-30', 'is_current' => false]),
            ];
            AcademicSession::create(['school_id' => $school->id, 'name' => '2026/2027 - First Semester', 'academic_year' => '2026/2027', 'semester' => 'first', 'starts_on' => '2026-09-14', 'ends_on' => '2027-01-29', 'is_current' => true]);

            [$admin, $examOfficer] = $this->createStaff($school);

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
            $this->setUpResultPolicy($school, $admin);

            $students = $this->createStudents($school, $department);
            $owed = $this->importOpeningBalances($school, $admin, $students);

            foreach ($sessions as $semester => $session) {
                $this->registerCourses($students, $owed, $session, $courses, $examOfficer);

                foreach (array_keys(self::COURSES) as $levelIndex => $levelCode) {
                    foreach (array_values($courses[$levelCode][$semester]) as $day => $course) {
                        $opens = CarbonImmutable::parse(self::EXAMS_FROM[$semester])->addDays($day)->setTime([9, 11, 14][$levelIndex], 0);
                        $this->runExam($course, $session, $examOfficer, $opens);
                    }
                }
            }
        });

        $this->command?->info(self::NAME.' is ready to compile: Computer Science (Diploma), D1, D2 and D3, both semesters of '.self::ACADEMIC_YEAR.'. Log in as admin@'.self::STAFF_DOMAIN.' (password "'.self::PASSWORD.'").');
    }

    /**
     * @return array{0: User, 1: User} the Admin and the Exam Officer
     */
    private function createStaff(School $school): array
    {
        return array_map(fn (array $staff): User => User::factory()->staff()->create([
            'school_id' => $school->id,
            'name' => $staff[1],
            'gender' => $staff[2],
            'email' => $staff[3].'@'.self::STAFF_DOMAIN,
            'staff_id' => $staff[4],
            'role' => $staff[0],
            'password' => self::PASSWORD,
        ]), [
            [UserRole::Admin, 'Comfort Udoh', 'female', 'admin', 'KWP-ADM-001'],
            [UserRole::ExamOfficer, 'Ekaette Bassey', 'female', 'examofficer', 'KWP-EXO-001'],
        ]);
    }

    /**
     * The Diploma result policy, the way a school would set it up: the
     * 5-point grading scheme copied from its template unchanged, promotion
     * rules that never withdraw anyone (Promote at CGPA 1.00 or more,
     * otherwise Probation, which still moves the student up), both confirmed,
     * and a policy version with the template's settings activated from this
     * academic year.
     */
    private function setUpResultPolicy(School $school, User $admin): void
    {
        $template = GradingSchemeTemplates::UNIVERSITY_5_POINT;

        $scheme = app(SaveGradingScheme::class)->handle($school->id, null, [
            ...GradingSchemeTemplates::all()[$template],
            'name' => 'Diploma 5-point',
            'template_key' => $template,
        ], confirm: true, user: $admin);

        $ruleSet = app(SavePromotionRuleSet::class)->handle($school->id, null, [
            'name' => 'Diploma promotion (no withdrawal)',
            'rules' => [
                ['outcome' => 'promote', 'level_movement' => 'next', 'sets_academic_status' => null, 'min_cgpa' => '1.00'],
                ['outcome' => 'probation', 'level_movement' => 'next', 'sets_academic_status' => null],
            ],
        ], confirm: true, user: $admin);

        $policy = ResultPolicy::query()->firstOrCreate(['school_id' => $school->id, 'scope_key' => 'diploma'], ['programme_type' => 'diploma']);
        $version = app(SaveResultPolicyVersion::class)->handle($policy, null, [
            ...CreateResultPolicyFromTemplate::SETTINGS,
            'grading_scheme_id' => $scheme->id,
            'promotion_rule_set_id' => $ruleSet->id,
        ], $admin);

        app(ActivateResultPolicyVersion::class)->handle($version, self::ACADEMIC_YEAR, $admin);
    }

    /**
     * STUDENTS_PER_LEVEL students on each level, matric numbers by entry
     * year (KWP/COM/25/001 on D1, .../24/... on D2, .../23/... on D3). Each
     * one's ability is spread over 30-93 and not in matric order; the three
     * lowest of each level (under 40) are the weak ones.
     *
     * @return array<int, Student> in matric order
     */
    private function createStudents(School $school, Department $department): array
    {
        $students = [];

        foreach (self::LEVELS as $levelIndex => [$levelCode, , , $entryYear]) {
            for ($position = 0; $position < self::STUDENTS_PER_LEVEL; $position++) {
                $number = $position + 1;
                $student = Student::create([
                    'school_id' => $school->id,
                    'department_id' => $department->id,
                    'matric_number' => sprintf('KWP/COM/%02d/%03d', $entryYear % 100, $number),
                    'name' => self::NAMES[$levelIndex * self::STUDENTS_PER_LEVEL + $position],
                    'email' => sprintf('com.%02d.%03d@%s', $entryYear % 100, $number, self::STUDENT_DOMAIN),
                    'password' => self::PASSWORD,
                    'level' => $levelCode,
                    'entry_level_code' => 'D1',
                    'entry_academic_year' => $entryYear.'/'.($entryYear + 1),
                    'academic_status' => Student::ACTIVE,
                ]);

                $this->abilities[$student->id] = 30 + ($position * 7 % self::STUDENTS_PER_LEVEL) * 3.3;
                $students[] = $student;
            }
        }

        usort($students, fn (Student $a, Student $b): int => strcmp($a->matric_number, $b->matric_number));

        return $students;
    }

    private function isWeak(Student $student): bool
    {
        return $this->abilities[$student->id] < 40;
    }

    /**
     * The D2 and D3 students' records from before Lumix, through the same
     * template and import the school would use: 30 units a year; a weak
     * student failed the two OWED courses (6 units) and scraped an E in
     * everything else, so their CGPA is under 1.00; the others passed
     * everything, with grade points that follow their ability.
     *
     * @param  array<int, Student>  $students
     * @return array<int, array<int, string>> the codes each weak student still owes, by student id
     */
    private function importOpeningBalances(School $school, User $admin, array $students): array
    {
        $path = tempnam(sys_get_temp_dir(), 'opening-balances').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName(ImportOpeningBalances::BALANCES);
        $writer->addRow(Row::fromValues(ImportOpeningBalances::BALANCE_COLUMNS));

        $owed = [];
        $years = ['D2' => 1, 'D3' => 2];

        foreach ($students as $student) {
            if (! isset($years[$student->level])) {
                continue;
            }

            $ctcr = 30 * $years[$student->level];

            if ($this->isWeak($student)) {
                $owed[$student->id] = self::OWED[$student->level];
                $ctce = $ctcr - 6;
                $ctgp = $ctce;
            } else {
                $ctce = $ctcr;
                $ctgp = (int) round($ctcr * min(5, 1 + ($this->abilities[$student->id] - 30) / 12));
            }

            $writer->addRow(Row::fromValues([$student->matric_number, 'COM', $ctcr, $ctce, $ctgp, number_format(round($ctgp / $ctcr, 2), 2, '.', '')]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName(ImportOpeningBalances::OUTSTANDING);
        $writer->addRow(Row::fromValues(ImportOpeningBalances::OUTSTANDING_COLUMNS));

        foreach ($students as $student) {
            foreach ($owed[$student->id] ?? [] as $code) {
                $writer->addRow(Row::fromValues([$student->matric_number, 'COM', $code, 3, 0]));
            }
        }

        $writer->close();

        try {
            $result = app(ImportOpeningBalances::class)->handle($school->id, $admin, $path, 'opening-balances.xlsx');
        } finally {
            @unlink($path);
        }

        if (! $result['imported'] || $result['warnings'] !== []) {
            throw new RuntimeException('The opening balances were not imported cleanly: '.json_encode([...$result['errors'], ...$result['warnings']]));
        }

        return $owed;
    }

    /**
     * Every student's list for the semester through the real workflow: their
     * level's core courses allocated, one of the two electives added (the
     * first for odd-numbered students, the second for even), the owed course
     * of this semester added as a carryover, submitted, and approved by the
     * Exam Officer.
     *
     * @param  array<int, Student>  $students
     * @param  array<int, array<int, string>>  $owed
     * @param  array<string, array<string, array<string, Course>>>  $courses
     */
    private function registerCourses(array $students, array $owed, AcademicSession $session, array $courses, User $examOfficer): void
    {
        $semester = (string) $session->semester;
        $byCode = collect($courses)->flatMap(fn (array $semesters): array => array_merge(...array_values($semesters)));

        foreach ($students as $index => $student) {
            $electives = array_values(array_filter($courses[$student->level][$semester], fn (Course $course): bool => $course->is_elective));

            $submission = CourseRegistrationSubmission::forStudent($student, $session);
            $submission->allocateCoreCourses();
            $submission->addCourse($electives[$index % 2]);

            foreach ($owed[$student->id] ?? [] as $code) {
                if ($byCode[$code]->semester === $semester) {
                    $submission->addCourse($byCode[$code]);
                }
            }

            $submission->submit();
            $submission->approve($examOfficer);
        }
    }
}
