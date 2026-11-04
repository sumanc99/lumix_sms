<?php

namespace Database\Seeders;

use App\Actions\SetLevelProgrammeTypes;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Adds ONE test school, "Hope Rising", next to whatever schools already
 * exist (nothing else is touched), ready for progression paths to be set up
 * by hand:
 *
 *  - levels 100L-500L (Degree) and D1-D3 (Diploma), typed through the
 *    audited SetLevelProgrammeTypes action;
 *  - 3 Degree faculties and 3 Diploma schools, one department each;
 *  - 5 students on every level a department has courses for (110 in all);
 *  - 3 first-semester courses per department per level (2 core, 1 elective),
 *    all marked as using CBT;
 *  - the 2026/2027 First Semester session, current; no other session;
 *  - 1 Admin and 1 Exam Officer. No progression paths.
 *
 * Everyone uses the password "password". Run it with:
 *   php artisan db:seed --class=HopeRisingSeeder
 */
class HopeRisingSeeder extends Seeder
{
    public const NAME = 'Hope Rising';

    public const PASSWORD = 'password';

    public const STAFF_DOMAIN = 'hoperising.test';

    public const STUDENT_DOMAIN = 'students.hoperising.test';

    /**
     * Faculty => programme type, department name, department code, and the
     * department's courses per level: [code, title, credit units, elective].
     *
     * @var array<string, array{programme: string, department: string, code: string, courses: array<string, array<int, array{0: string, 1: string, 2: int, 3: bool}>>}>
     */
    private const STRUCTURE = [
        'Faculty of Science' => ['programme' => 'degree', 'department' => 'Computer Science', 'code' => 'CSC', 'courses' => [
            '100L' => [['CSC101', 'Introduction to Computer Science', 3, false], ['CSC103', 'Introduction to Problem Solving', 2, false], ['CSC105', 'Digital Literacy', 2, true]],
            '200L' => [['CSC201', 'Computer Programming I', 3, false], ['CSC203', 'Discrete Structures', 3, false], ['CSC205', 'Web Technologies', 2, true]],
            '300L' => [['CSC301', 'Data Structures and Algorithms', 3, false], ['CSC303', 'Operating Systems', 3, false], ['CSC305', 'Mobile Application Development', 2, true]],
            '400L' => [['CSC401', 'Software Engineering', 3, false], ['CSC403', 'Artificial Intelligence', 3, false], ['CSC405', 'Cloud Computing', 2, true]],
        ]],
        'Faculty of Management Sciences' => ['programme' => 'degree', 'department' => 'Accounting', 'code' => 'ACC', 'courses' => [
            '100L' => [['ACC101', 'Principles of Accounting I', 3, false], ['ACC103', 'Introduction to Business', 2, false], ['ACC105', 'Business Communication', 2, true]],
            '200L' => [['ACC201', 'Financial Accounting I', 3, false], ['ACC203', 'Cost Accounting', 3, false], ['ACC205', 'Introduction to Taxation', 2, true]],
            '300L' => [['ACC301', 'Advanced Financial Accounting', 3, false], ['ACC303', 'Management Accounting', 3, false], ['ACC305', 'Public Sector Accounting', 2, true]],
            '400L' => [['ACC401', 'Auditing and Assurance', 3, false], ['ACC403', 'Corporate Financial Reporting', 3, false], ['ACC405', 'Forensic Accounting', 2, true]],
        ]],
        'Faculty of Engineering' => ['programme' => 'degree', 'department' => 'Electrical and Electronic Engineering', 'code' => 'EEE', 'courses' => [
            '100L' => [['EEE101', 'Introduction to Electrical Engineering', 3, false], ['EEE103', 'Engineering Drawing', 2, false], ['EEE105', 'Workshop Practice', 2, true]],
            '200L' => [['EEE201', 'Circuit Theory I', 3, false], ['EEE203', 'Electrical Measurements', 3, false], ['EEE205', 'Engineering Mathematics Applications', 2, true]],
            '300L' => [['EEE301', 'Electromagnetic Fields', 3, false], ['EEE303', 'Analogue Electronics', 3, false], ['EEE305', 'Renewable Energy Systems', 2, true]],
            '400L' => [['EEE401', 'Power Systems I', 3, false], ['EEE403', 'Digital Signal Processing', 3, false], ['EEE405', 'Embedded Systems', 2, true]],
            '500L' => [['EEE501', 'Control Systems Engineering', 3, false], ['EEE503', 'High Voltage Engineering', 3, false], ['EEE505', 'Telecommunication Networks', 2, true]],
        ]],
        'School of Applied Sciences' => ['programme' => 'diploma', 'department' => 'Science Laboratory Technology', 'code' => 'SLT', 'courses' => [
            'D1' => [['SLT111', 'General Laboratory Techniques', 3, false], ['SLT113', 'General Chemistry I', 3, false], ['SLT115', 'Introduction to Biology Laboratory', 2, true]],
            'D2' => [['SLT211', 'Analytical Chemistry', 3, false], ['SLT213', 'Microbiology Techniques', 3, false], ['SLT215', 'Laboratory Management', 2, true]],
            'D3' => [['SLT311', 'Instrumental Methods of Analysis', 3, false], ['SLT313', 'Biochemistry Techniques', 3, false], ['SLT315', 'Quality Control and Assurance', 2, true]],
        ]],
        'School of Business Studies' => ['programme' => 'diploma', 'department' => 'Business Administration and Management', 'code' => 'BAM', 'courses' => [
            'D1' => [['BAM111', 'Principles of Management', 3, false], ['BAM113', 'Business Mathematics', 2, false], ['BAM115', 'Office Practice', 2, true]],
            'D2' => [['BAM211', 'Human Resource Management', 3, false], ['BAM213', 'Principles of Marketing', 3, false], ['BAM215', 'Entrepreneurship Development', 2, true]],
            'D3' => [['BAM311', 'Business Policy and Strategy', 3, false], ['BAM313', 'Small Business Management', 3, false], ['BAM315', 'Customer Relationship Management', 2, true]],
        ]],
        'School of Engineering Technology' => ['programme' => 'diploma', 'department' => 'Computer Engineering Technology', 'code' => 'CET', 'courses' => [
            'D1' => [['CET111', 'Basic Electronics', 3, false], ['CET113', 'Introduction to Programming', 3, false], ['CET115', 'Technical Drawing', 2, true]],
            'D2' => [['CET211', 'Digital Electronics', 3, false], ['CET213', 'Computer Hardware Maintenance', 3, false], ['CET215', 'Networking Fundamentals', 2, true]],
            'D3' => [['CET311', 'Microprocessor Systems', 3, false], ['CET313', 'Computer Architecture', 3, false], ['CET315', 'Network Security Basics', 2, true]],
        ]],
    ];

    /**
     * Code, name, programme type and order of every level.
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: int}>
     */
    private const LEVELS = [
        ['100L', '100 Level', 'degree', 100], ['200L', '200 Level', 'degree', 200], ['300L', '300 Level', 'degree', 300],
        ['400L', '400 Level', 'degree', 400], ['500L', '500 Level', 'degree', 500],
        ['D1', 'Diploma 1', 'diploma', 610], ['D2', 'Diploma 2', 'diploma', 620], ['D3', 'Diploma 3', 'diploma', 630],
    ];

    public const STUDENTS_PER_LEVEL = 5;

    /**
     * How many years ago a student at this level started (entry year and
     * matric year follow from it). Everyone entered at the first level.
     *
     * @var array<string, int>
     */
    private const YEARS_IN = ['100L' => 0, '200L' => 1, '300L' => 2, '400L' => 3, '500L' => 4, 'D1' => 0, 'D2' => 1, 'D3' => 2];

    /**
     * Used first, in this order; then FIRST_NAMES x LAST_NAMES.
     *
     * @var array<int, string>
     */
    private const NAMES = [
        'Adaobi Okafor', 'Tunde Bakare', 'Maryam Bello', 'Kelechi Anyanwu', 'Folake Adeleke',
        'Ibrahim Garba', 'Nneka Udeh', 'Segun Oyewole', 'Aisha Tanko', 'Chidi Ekwueme',
        'Yetunde Afolabi', 'Abdullahi Sani', 'Ebere Nwachukwu', 'Gbenga Olatunji', 'Hadiza Lawan',
        'Ifeanyi Ozor', 'Moji Akintola', 'Usman Shehu', 'Chiamaka Obi', 'Rotimi Adewale',
        'Zara Mohammed', 'Obiora Nweke', 'Funmilayo Ige', 'Aminu Kabir', 'Ogechi Iroha',
        'Babatunde Coker', 'Rukayya Idris', 'Somto Agu', 'Temitope Oladipo', 'Nasiru Dauda',
    ];

    /** @var array<int, string> */
    private const FIRST_NAMES = [
        'Amarachi', 'Bashir', 'Chisom', 'Dayo', 'Esther', 'Farouk', 'Gift', 'Habiba', 'Ikechukwu', 'Jumoke',
        'Kehinde', 'Lami', 'Mobolaji', 'Nkem', 'Olumide', 'Precious', 'Rahma', 'Sodiq', 'Tobenna', 'Ugochi',
        'Victor', 'Wuraola', 'Yusuf', 'Zainab', 'Adamu', 'Blessing', 'Chukwudi', 'Deborah', 'Emmanuel', 'Fiyin',
    ];

    /** @var array<int, string> */
    private const LAST_NAMES = [
        'Okeke', 'Adesanya', 'Bello', 'Onuoha', 'Ajayi', 'Lawal', 'Ezenwa', 'Ogunleye', 'Abdullahi', 'Okorie',
        'Olabode', 'Yakubu', 'Nwosu', 'Akande', 'Haruna', 'Uzor', 'Oyebanji', 'Suleiman', 'Eze', 'Adigun',
        'Mustapha', 'Chukwuma', 'Fasanya', 'Danladi', 'Okon', 'Alabi', 'Isah', 'Nnamdi', 'Ogundele', 'Waziri',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('HopeRisingSeeder creates test data, so it will not run in production.');
        }

        if (School::query()->where('name', self::NAME)->orWhere('slug', 'hope-rising')->exists()) {
            throw new RuntimeException('A school called "'.self::NAME.'" already exists; nothing was created.');
        }

        DB::transaction(function (): void {
            $school = School::create([
                'name' => self::NAME,
                'short_name' => 'HRU',
                'slug' => 'hope-rising',
                'address' => '7 Unity Crescent, Garden City Layout, Enugu, Nigeria',
                'email' => 'info@'.self::STAFF_DOMAIN,
                'phone' => '08027654321',
                'is_active' => true,
            ]);

            $this->createLevels($school);

            $session = AcademicSession::create([
                'school_id' => $school->id,
                'name' => '2026/2027 - First Semester',
                'academic_year' => '2026/2027',
                'semester' => 'first',
                'starts_on' => '2026-09-14',
                'ends_on' => '2027-01-29',
                'is_current' => true,
            ]);

            $this->createStaff($school);

            foreach (self::STRUCTURE as $facultyName => $setup) {
                $faculty = Faculty::create(['school_id' => $school->id, 'name' => $facultyName, 'programme_type' => $setup['programme']]);

                $department = Department::create([
                    'school_id' => $school->id,
                    'faculty_id' => $faculty->id,
                    'name' => $setup['department'],
                    'code' => $setup['code'],
                    'programme_type' => $setup['programme'],
                ]);

                $this->createCourses($school, $department, $setup['courses']);
            }

            $this->fillLevels($school);
        });
    }

    /**
     * Levels are created untyped, then typed through the same audited action
     * the lumix:set-level-programme-types command uses.
     */
    private function createLevels(School $school): void
    {
        $mapping = [];

        foreach (self::LEVELS as [$code, $name, $programmeType, $order]) {
            Level::create(['school_id' => $school->id, 'code' => $code, 'name' => $name, 'sort_order' => $order]);
            $mapping[$code] = $programmeType;
        }

        app(SetLevelProgrammeTypes::class)->apply($school, $mapping, 'HopeRisingSeeder');
    }

    private function createStaff(School $school): void
    {
        foreach ([
            [UserRole::Admin, 'Grace Adebayo', 'female', 'admin', 'HRU-ADM-001'],
            [UserRole::ExamOfficer, 'Samuel Okoro', 'male', 'examofficer', 'HRU-EXO-001'],
        ] as [$role, $name, $gender, $emailLocal, $staffId]) {
            User::factory()->staff()->create([
                'school_id' => $school->id,
                'name' => $name,
                'gender' => $gender,
                'email' => $emailLocal.'@'.self::STAFF_DOMAIN,
                'staff_id' => $staffId,
                'role' => $role,
                'password' => self::PASSWORD,
            ]);
        }
    }

    /**
     * @param  array<string, array<int, array{0: string, 1: string, 2: int, 3: bool}>>  $courses
     */
    private function createCourses(School $school, Department $department, array $courses): void
    {
        foreach ($courses as $levelCode => $list) {
            foreach ($list as [$code, $title, $units, $isElective]) {
                Course::create([
                    'school_id' => $school->id,
                    'department_id' => $department->id,
                    'level_code' => $levelCode,
                    'semester' => 'first',
                    'code' => $code,
                    'title' => $title,
                    'credit_units' => $units,
                    'is_elective' => $isElective,
                    'is_cbt' => true,
                ]);
            }
        }
    }

    /**
     * Brings every level of every department up to STUDENTS_PER_LEVEL
     * students, keeping the ones already there. Matric numbers continue
     * within the department and entry year (e.g. HRU/CSC/26/003), and names
     * already used in the school are skipped. Returns how many were created.
     */
    public function fillLevels(School $school): int
    {
        $session = AcademicSession::query()->where('school_id', $school->id)->where('academic_year', '2026/2027')->where('semester', 'first')->firstOrFail();
        $currentStartYear = (int) substr((string) $session->academic_year, 0, 4);
        $usedNames = Student::query()->where('school_id', $school->id)->pluck('name')->flip();
        $names = (function () use ($usedNames): Generator {
            foreach ($this->namePool() as $name) {
                if (! $usedNames->has($name)) {
                    yield $name;
                }
            }
        })();
        $created = 0;

        foreach (self::STRUCTURE as $setup) {
            $department = Department::query()->where('school_id', $school->id)->where('code', $setup['code'])->firstOrFail();

            foreach (array_keys($setup['courses']) as $levelCode) {
                $missing = self::STUDENTS_PER_LEVEL - Student::query()->where('department_id', $department->id)->where('level', $levelCode)->count();
                $entryStart = $currentStartYear - self::YEARS_IN[$levelCode];
                $yearSuffix = substr((string) $entryStart, 2);
                $prefix = "HRU/{$department->code}/{$yearSuffix}/";
                $sequence = (int) Student::query()->where('school_id', $school->id)->where('matric_number', 'like', $prefix.'%')
                    ->pluck('matric_number')
                    ->map(fn (string $matric): int => (int) substr($matric, strlen($prefix)))
                    ->max();

                for ($i = 0; $i < $missing; $i++) {
                    $sequence++;

                    Student::create([
                        'school_id' => $school->id,
                        'department_id' => $department->id,
                        'matric_number' => sprintf('%s%03d', $prefix, $sequence),
                        'name' => $names->current(),
                        'email' => sprintf('%s.%s.%03d@%s', strtolower($department->code), $yearSuffix, $sequence, self::STUDENT_DOMAIN),
                        'password' => self::PASSWORD,
                        'level' => $levelCode,
                        'entry_level_code' => $department->programme_type === 'degree' ? '100L' : 'D1',
                        'entry_academic_year' => $entryStart.'/'.($entryStart + 1),
                        'academic_status' => Student::ACTIVE,
                    ]);

                    $names->next();
                    $created++;
                }
            }
        }

        return $created;
    }

    /**
     * NAMES, then every first name with a different surname each round, so
     * no full name repeats.
     *
     * @return Generator<int, string>
     */
    private function namePool(): Generator
    {
        yield from self::NAMES;

        $lastCount = count(self::LAST_NAMES);

        for ($round = 0; $round < $lastCount; $round++) {
            foreach (self::FIRST_NAMES as $index => $first) {
                yield $first.' '.self::LAST_NAMES[($index + $round * 7) % $lastCount];
            }
        }
    }
}
