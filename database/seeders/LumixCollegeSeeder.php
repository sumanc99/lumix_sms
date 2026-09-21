<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Replaces every school in the database with ONE complete test school,
 * "Lumix College of Technology", so the whole application can be walked
 * through in the browser, one actor at a time.
 *
 * What is removed: every school and everything that belongs to it (its
 * faculties, departments, levels, staff, students, sessions, courses,
 * registrations, CBTs, attempts, assessments and results). What is kept:
 * roles, permissions and the Super Admin account (it belongs to no school).
 *
 * What is created:
 *  - 2 faculties (Science: CSC, MTH, PHY; Engineering: CVE, EEE), 100-400 levels;
 *  - 1 Admin, 1 Exam Officer, 1 HOD per department, 3 lecturers per department;
 *  - 5 students per department per level (100 in all);
 *  - sessions: two past semesters, the CURRENT first semester of 2026/2027,
 *    and its second semester (not current);
 *  - courses: 4 per level per department, faculty electives shared by a
 *    faculty's departments, 2 school-wide electives (via CourseSeeder), with
 *    lecturers assigned (via LecturerSeeder);
 *  - course lists in every state (approved, submitted, rejected, draft, none),
 *    including carry-over courses, built through the real registration workflow;
 *  - lecturer-recorded assessments with a few marks;
 *  - CBTs in every state and their attempts (LumixCollegeCbtSeeder).
 *
 * Everything uses the password "password". Run it with:
 *   php artisan db:seed --class=LumixCollegeSeeder
 */
class LumixCollegeSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public const STAFF_DOMAIN = 'lumixcollege.test';

    public const STUDENT_DOMAIN = 'students.lumixcollege.test';

    /**
     * Faculty => [department name => code].
     *
     * @var array<string, array<string, string>>
     */
    private const STRUCTURE = [
        'Faculty of Science' => ['Computer Science' => 'CSC', 'Mathematics' => 'MTH', 'Physics' => 'PHY'],
        'Faculty of Engineering' => ['Civil Engineering' => 'CVE', 'Electrical Engineering' => 'EEE'],
    ];

    /**
     * Department code => [HOD, lecturers]; each person is [name, gender].
     *
     * @var array<string, array{hod: array{0: string, 1: string}, lecturers: array<int, array{0: string, 1: string}>}>
     */
    private const STAFF = [
        'CSC' => ['hod' => ['Dr. Ibrahim Danladi', 'male'], 'lecturers' => [['Mr. Segun Afolabi', 'male'], ['Mrs. Ngozi Eze', 'female'], ['Dr. Yusuf Abdullahi', 'male']]],
        'MTH' => ['hod' => ['Dr. Funmilayo Adebayo', 'female'], 'lecturers' => [['Mrs. Blessing Okafor', 'female'], ['Mr. Kelechi Nnamdi', 'male'], ['Dr. Aisha Mohammed', 'female']]],
        'PHY' => ['hod' => ['Dr. Emmanuel Okoro', 'male'], 'lecturers' => [['Dr. Oluwaseun Ajayi', 'male'], ['Mr. Peter Ogunleye', 'male'], ['Mrs. Grace Effiong', 'female']]],
        'CVE' => ['hod' => ['Engr. Dr. Halima Bello', 'female'], 'lecturers' => [['Engr. Musa Garba', 'male'], ['Mrs. Chiamaka Udeh', 'female'], ['Mr. David Ikenna', 'male']]],
        'EEE' => ['hod' => ['Dr. Tunde Bakare', 'male'], 'lecturers' => [['Engr. Femi Olawale', 'male'], ['Dr. Rukayya Sani', 'female'], ['Mr. Victor Nwachukwu', 'male']]],
    ];

    /** @var array<int, string> */
    private const FIRST_NAMES = [
        'Chinedu', 'Amaka', 'Tolu', 'Zainab', 'Emeka', 'Ifeoma', 'Bola', 'Hauwa', 'Obinna', 'Kemi',
        'Uche', 'Fatima', 'Damilola', 'Nkechi', 'Ayo', 'Halima', 'Ikenna', 'Titi', 'Musa', 'Chioma',
        'Sola', 'Ngozi', 'Yakubu', 'Adaora', 'Femi', 'Bukola', 'Ebuka', 'Salamatu', 'Kunle', 'Ronke',
    ];

    /** @var array<int, string> */
    private const LAST_NAMES = [
        'Okonkwo', 'Adeyemi', 'Ibrahim', 'Nwankwo', 'Balogun', 'Suleiman', 'Eze', 'Ogunbanjo', 'Abubakar', 'Onyeama',
        'Adekunle', 'Lawal', 'Chukwu', 'Olaniyan', 'Umar', 'Nnadi', 'Fashola', 'Danjuma', 'Okeke', 'Akinola',
        'Yusuf', 'Igwe', 'Salako', 'Mustapha', 'Ezekwesili', 'Ogundipe', 'Hassan', 'Obasi', 'Ajibade', 'Musa',
    ];

    /**
     * Entry year (last two digits) per level, used in matric numbers.
     *
     * @var array<string, string>
     */
    private const ENTRY_YEARS = ['100L' => '26', '200L' => '25', '300L' => '24', '400L' => '23'];

    private const STUDENTS_PER_LEVEL = 5;

    public function run(): void
    {
        // it deletes every school, so it must never run against real data
        if (app()->isProduction()) {
            throw new RuntimeException('LumixCollegeSeeder deletes every school and rebuilds a test school, so it will not run in production.');
        }

        $this->removeExistingSchools();
        $this->call(RolePermissionSeeder::class);

        $school = $this->createSchool();

        $roles = collect(['Admin', 'HOD', 'Lecturer', 'Exam Officer'])
            ->mapWithKeys(fn (string $name): array => [$name => Role::firstOrCreate(['name' => $name])])
            ->all();

        $levels = $this->createLevels($school);
        $departments = $this->createStructure($school);
        $sessions = $this->createSessions($school);
        $session = $sessions['current'];

        $this->createAdminAndExamOfficer($school, $roles);
        $this->createDepartmentStaff($school, $departments, $roles);
        $students = $this->createStudents($school, $departments, $levels);

        // courses (department, faculty-shared and school-wide) and their lecturers
        $this->call(CourseSeeder::class);
        $this->makeSomeCoursesElective($school);
        $this->call(LecturerSeeder::class);
        $this->addSecondLecturerAcrossDepartments($school, $session);

        $this->createCourseLists($departments, $students, $session);
        $this->createLecturerAssessments($school, $session);

        $this->call(LumixCollegeCbtSeeder::class);

        $this->report($school);
    }

    /**
     * Every school goes, and (through the database's cascading foreign keys)
     * everything that belongs to one. Roles, permissions and the Super Admin
     * have no school and are untouched.
     */
    private function removeExistingSchools(): void
    {
        $logos = School::query()->whereNotNull('logo_path')->pluck('logo_path');

        DB::transaction(function (): void {
            // students first: their level reference is restricted, and MySQL checks it row by row
            DB::table('students')->delete();
            DB::table('schools')->delete();
        });

        $logos->each(fn (string $path) => Storage::disk('public')->delete($path));
    }

    private function createSchool(): School
    {
        return School::create([
            'name' => 'Lumix College of Technology',
            'short_name' => 'LCT',
            'slug' => 'lumix-college-of-technology',
            'address' => '12 Innovation Avenue, Technology District, Ikeja, Lagos, Nigeria',
            'email' => 'info@'.self::STAFF_DOMAIN,
            'phone' => '08031234567',
            'logo_path' => $this->createLogo(),
            'is_active' => true,
        ]);
    }

    /**
     * A simple generated logo (initials on a coloured square), stored where
     * the School form's logo upload keeps its files.
     */
    private function createLogo(): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $size = 256;
        $image = imagecreatetruecolor($size, $size);
        $navy = imagecolorallocate($image, 24, 52, 105);
        $gold = imagecolorallocate($image, 245, 190, 40);
        $white = imagecolorallocate($image, 255, 255, 255);

        imagefilledrectangle($image, 0, 0, $size, $size, $navy);
        imagefilledellipse($image, $size / 2, $size / 2, 200, 200, $gold);
        imagefilledellipse($image, $size / 2, $size / 2, 176, 176, $navy);
        imagestring($image, 5, 104, 118, 'LCT', $white);
        imagestring($image, 2, 74, 140, 'LUMIX COLLEGE', $white);

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        $path = 'school-logos/lumix-college-of-technology.png';
        Storage::disk('public')->put($path, $png, 'public');

        return $path;
    }

    /**
     * @return array<string, Level> keyed by level code
     */
    private function createLevels(School $school): array
    {
        $levels = [];

        foreach (array_slice(LevelSeeder::DEFAULT_LEVELS, 0, 4) as $level) {
            $levels[$level['code']] = Level::create($level + ['school_id' => $school->id]);
        }

        return $levels;
    }

    /**
     * @return array<string, Department> keyed by department code
     */
    private function createStructure(School $school): array
    {
        $departments = [];

        foreach (self::STRUCTURE as $facultyName => $list) {
            $faculty = Faculty::create(['school_id' => $school->id, 'name' => $facultyName]);

            foreach ($list as $name => $code) {
                $departments[$code] = Department::create([
                    'school_id' => $school->id,
                    'faculty_id' => $faculty->id,
                    'name' => $name,
                    'code' => $code,
                ]);
            }
        }

        return $departments;
    }

    /**
     * Two past semesters, the current first semester, and the next (second) one.
     *
     * @return array{current: AcademicSession, next: AcademicSession}
     */
    private function createSessions(School $school): array
    {
        $this->call(AcademicSessionSeeder::class);

        $next = AcademicSession::create([
            'school_id' => $school->id,
            'name' => '2026/2027 - Second Semester',
            'semester' => 'second',
            'starts_on' => '2027-02-15',
            'ends_on' => '2027-06-30',
            'is_current' => false,
        ]);

        return ['current' => AcademicSession::currentFor($school->id), 'next' => $next];
    }

    /**
     * @param  array<string, Role>  $roles
     */
    private function createAdminAndExamOfficer(School $school, array $roles): void
    {
        $this->staff($school, null, $roles['Admin'], 'Adaeze Nwosu', 'female', 'admin', 'LCT-ADM-001');
        $this->staff($school, null, $roles['Exam Officer'], 'Chukwuemeka Obi', 'male', 'examofficer', 'LCT-EXO-001');
    }

    /**
     * @param  array<string, Department>  $departments
     * @param  array<string, Role>  $roles
     */
    private function createDepartmentStaff(School $school, array $departments, array $roles): void
    {
        foreach (self::STAFF as $code => $people) {
            $department = $departments[$code];
            $slug = strtolower($code);

            [$name, $gender] = $people['hod'];
            $hod = $this->staff($school, $department, $roles['HOD'], $name, $gender, "hod.{$slug}", "LCT-HOD-{$code}");
            $department->update(['hod_id' => $hod->id]);

            foreach ($people['lecturers'] as $index => [$name, $gender]) {
                $number = $index + 1;
                $this->staff($school, $department, $roles['Lecturer'], $name, $gender, "lecturer.{$slug}.{$number}", "LCT-LEC-{$code}-{$number}");
            }
        }
    }

    private function staff(School $school, ?Department $department, Role $role, string $name, string $gender, string $emailLocal, string $staffId): User
    {
        $user = User::factory()->staff()->create([
            'school_id' => $school->id,
            'department_id' => $department?->id,
            'name' => $name,
            'gender' => $gender,
            'email' => $emailLocal.'@'.self::STAFF_DOMAIN,
            'staff_id' => $staffId,
        ]);

        $user->roles()->attach($role->id);

        return $user;
    }

    /**
     * 5 students per department per level.
     *
     * @param  array<string, Department>  $departments
     * @param  array<string, Level>  $levels
     * @return Collection<string, Collection<int, Student>> keyed "CSC|200L", students in matric order
     */
    private function createStudents(School $school, array $departments, array $levels): Collection
    {
        $counter = 0;
        $groups = collect();

        foreach ($departments as $code => $department) {
            foreach ($levels as $levelCode => $level) {
                $group = collect();

                for ($seq = 1; $seq <= self::STUDENTS_PER_LEVEL; $seq++) {
                    $name = self::FIRST_NAMES[$counter % count(self::FIRST_NAMES)].' '.self::LAST_NAMES[($counter * 7 + 3) % count(self::LAST_NAMES)];
                    $counter++;

                    $group->push(Student::factory()->create([
                        'school_id' => $school->id,
                        'department_id' => $department->id,
                        'name' => $name,
                        'matric_number' => sprintf('LCT/%s/%s/%03d', $code, self::ENTRY_YEARS[$levelCode], $seq),
                        'email' => sprintf('%s.%d.%02d@%s', strtolower($code), (int) $level->sort_order, $seq, self::STUDENT_DOMAIN),
                        'level' => $levelCode,
                    ]));
                }

                $groups->put("{$code}|{$levelCode}", $group);
            }
        }

        return $groups;
    }

    /**
     * CourseSeeder makes every department course compulsory; the last course of
     * each department's 100-300 levels becomes an elective so the lists have both.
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
     * LecturerSeeder gives a second lecturer to every fourth department
     * course; a few more courses get a second lecturer too, so co-teaching is
     * easy to find (100 and 200 level cores).
     */
    private function addSecondLecturerAcrossDepartments(School $school, AcademicSession $session): void
    {
        Course::query()->where('school_id', $school->id)->whereNotNull('department_id')
            ->where(fn ($query) => $query->where('code', 'like', '%101')->orWhere('code', 'like', '%201'))
            ->get()
            ->each(function (Course $course) use ($session): void {
                $current = $course->lecturersForSession($session)->pluck('users.id');
                $extra = User::query()
                    ->where('department_id', $course->department_id)
                    ->whereHas('roles', fn ($roles) => $roles->where('name', 'Lecturer'))
                    ->whereNotIn('id', $current)
                    ->orderBy('id')
                    ->value('id');

                if ($extra && $current->count() === 1) {
                    $course->assignLecturers([...$current->all(), $extra]);
                }
            });
    }

    /**
     * Builds every student's course list for the current session through the
     * real registration workflow (allocation, adding courses, submitting,
     * HOD approval or rejection):
     *
     *  - students 1-3 of each group: approved (200 and 300 level also get an elective);
     *  - student 4: submitted, waiting for the HOD;
     *  - student 5: 100 level = draft, 200 level = rejected by the HOD, 300 and 400 = nothing yet.
     *
     * Carry-overs (a lower-level course on a higher-level student, whose own
     * level is unchanged): 200 level student 1 (approved) and student 4
     * (submitted) each carry a 100 level course; 300 level student 2 carries
     * a 200 level course.
     *
     * @param  array<string, Department>  $departments
     * @param  Collection<string, Collection<int, Student>>  $students
     */
    private function createCourseLists(array $departments, Collection $students, AcademicSession $session): void
    {
        foreach ($students as $key => $group) {
            [$code, $levelCode] = explode('|', $key);
            $hod = User::query()->findOrFail($departments[$code]->hod_id);

            foreach ($group->values() as $index => $student) {
                $seq = $index + 1;
                $status = match (true) {
                    $seq <= 3 => 'approved',
                    $seq === 4 => 'submitted',
                    default => match ($levelCode) {
                        '100L' => 'draft',
                        '200L' => 'rejected',
                        default => 'none',
                    },
                };

                if ($status === 'none') {
                    continue;
                }

                $submission = CourseRegistrationSubmission::forStudent($student, $session);
                $submission->allocateCoreCourses();

                if (in_array($status, ['approved', 'submitted', 'rejected'], true)) {
                    if ($seq <= 2 && in_array($levelCode, ['200L', '300L'], true)) {
                        $this->addOwnLevelElective($submission, $seq === 2);
                    }

                    if (($levelCode === '200L' && in_array($seq, [1, 4], true)) || ($levelCode === '300L' && $seq === 2)) {
                        $this->addCarryOver($submission, $levelCode === '200L' ? '100L' : '200L');
                    }

                    $submission->submit();
                }

                if ($status === 'approved') {
                    $submission->approve($hod);
                }

                if ($status === 'rejected') {
                    $submission->reject($hod, 'Your list is missing the required departmental electives. Please review your courses and resubmit.');
                }
            }
        }
    }

    /**
     * An elective of the student's own level that is not a department course
     * (faculty-shared or school-wide); the first of them, or the last, so both kinds get used.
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

    /**
     * A few lecturer-recorded assessments (the results workflow's non-CBT
     * side): an open CA with marks, a finalized CA with marks, and an open CA
     * with no marks yet.
     */
    private function createLecturerAssessments(School $school, AcademicSession $session): void
    {
        $this->assessment($school, $session, 'CSC101', 'CA 1', 20, false, [14, 17, 11]);
        $this->assessment($school, $session, 'MTH201', 'CA 1', 20, true, [16, 12, 18]);
        $this->assessment($school, $session, 'PHY101', 'CA 1', 20, false, []);
    }

    /**
     * @param  array<int, int>  $scores  one per approved student, in matric order
     */
    private function assessment(School $school, AcademicSession $session, string $courseCode, string $title, int $max, bool $finalized, array $scores): void
    {
        $course = Course::query()->where('school_id', $school->id)->where('code', $courseCode)->firstOrFail();
        $lecturer = $course->lecturersForSession($session)->orderBy('users.id')->firstOrFail();

        $assessment = Assessment::create([
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'title' => $title,
            'type' => Assessment::TYPE_TEST,
            'max_score' => $max,
            'status' => Assessment::STATUS_OPEN,
            'created_by' => $lecturer->id,
        ]);

        $registrations = CourseRegistration::query()
            ->where('course_id', $course->id)
            ->where('academic_session_id', $session->id)
            ->where('status', 'approved')
            ->with('student')
            ->get()
            ->sortBy(fn (CourseRegistration $registration): string => $registration->student->matric_number)
            ->values();

        foreach ($scores as $index => $score) {
            $registration = $registrations[$index] ?? null;

            if (! $registration) {
                break;
            }

            AssessmentResult::create([
                'assessment_id' => $assessment->id,
                'course_registration_id' => $registration->id,
                'student_id' => $registration->student_id,
                'course_id' => $course->id,
                'academic_session_id' => $session->id,
                'score' => $score,
                'status' => AssessmentResult::RECORDED,
                'recorded_by' => $lecturer->id,
                'recorded_at' => now(),
            ]);
        }

        if ($finalized) {
            $assessment->update(['status' => Assessment::STATUS_FINALIZED, 'finalized_at' => now()]);
        }
    }

    private function report(School $school): void
    {
        if (! $this->command) {
            return;
        }

        $this->command->info("Seeded {$school->name}. Every account uses the password \"".self::PASSWORD.'".');
        $this->command->table(['Actor', 'Sign in at', 'Email'], [
            ['School Admin', '/admin', 'admin@'.self::STAFF_DOMAIN],
            ['Exam Officer', '/staff', 'examofficer@'.self::STAFF_DOMAIN],
            ['HOD (per department)', '/staff', 'hod.csc@ hod.mth@ hod.phy@ hod.cve@ hod.eee@ '.self::STAFF_DOMAIN],
            ['Lecturer (3 per department)', '/staff', 'lecturer.csc.1@ ... lecturer.eee.3@ '.self::STAFF_DOMAIN],
            ['Student', '/student', 'csc.200.01@ ... eee.400.05@ '.self::STUDENT_DOMAIN],
        ]);
    }
}
