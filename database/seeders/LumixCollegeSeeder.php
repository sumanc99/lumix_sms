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
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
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
 * the Super Admin account (it belongs to no school).
 *
 * What is created:
 *  - 2 faculties (Science: CSC, MTH, PHY; Engineering: CVE, EEE), 100-400 levels;
 *  - 1 Admin, 1 Exam Officer per school;
 *  - 5 students per department per level (100 in all);
 *  - sessions: two past semesters, the CURRENT first semester of 2026/2027,
 *    and its second semester (not current);
 *  - courses: 4 per level per department, faculty electives shared by a
 *    faculty's departments, 2 school-wide electives (via CourseSeeder);
 *  - course lists in every state (approved, submitted, rejected, draft, none),
 *    including carry-over courses, built through the real registration workflow;
 *  - manually-recorded assessments with a few marks;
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

        $school = $this->createSchool();

        $levels = $this->createLevels($school);
        $departments = $this->createStructure($school);
        $sessions = $this->createSessions($school);
        $session = $sessions['current'];

        [$admin, $examOfficer] = $this->createAdminAndExamOfficer($school);
        $students = $this->createStudents($school, $departments, $levels);

        // courses (department, faculty-shared and school-wide)
        $this->call(CourseSeeder::class);
        $this->makeSomeCoursesElective($school);

        $this->createCourseLists($students, $session, $admin);
        $this->createManualAssessments($school, $session, $examOfficer);

        $this->call(LumixCollegeCbtSeeder::class);

        $this->report($school);
    }

    /**
     * Every school goes, and (through the database's cascading foreign keys)
     * everything that belongs to one. The Super Admin has no school and is
     * untouched.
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
            'academic_year' => '2026/2027',
            'semester' => 'second',
            'starts_on' => '2027-02-15',
            'ends_on' => '2027-06-30',
            'is_current' => false,
        ]);

        return ['current' => AcademicSession::currentFor($school->id), 'next' => $next];
    }

    /**
     * @return array{0: User, 1: User} [Admin, Exam Officer]
     */
    private function createAdminAndExamOfficer(School $school): array
    {
        return [
            $this->staff($school, null, UserRole::Admin, 'Adaeze Nwosu', 'female', 'admin', 'LCT-ADM-001'),
            $this->staff($school, null, UserRole::ExamOfficer, 'Chukwuemeka Obi', 'male', 'examofficer', 'LCT-EXO-001'),
        ];
    }

    private function staff(School $school, ?Department $department, UserRole $role, string $name, string $gender, string $emailLocal, string $staffId): User
    {
        return User::factory()->staff()->create([
            'school_id' => $school->id,
            'department_id' => $department?->id,
            'name' => $name,
            'gender' => $gender,
            'email' => $emailLocal.'@'.self::STAFF_DOMAIN,
            'staff_id' => $staffId,
            'role' => $role,
        ]);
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
     * Builds every student's course list for the current session through the
     * real registration workflow (allocation, adding courses, submitting,
     * Admin approval or rejection):
     *
     *  - students 1-3 of each group: approved (200 and 300 level also get an elective);
     *  - student 4: submitted, waiting for the Admin;
     *  - student 5: 100 level = draft, 200 level = rejected by the Admin, 300 and 400 = nothing yet.
     *
     * Carry-overs (a lower-level course on a higher-level student, whose own
     * level is unchanged): 200 level student 1 (approved) and student 4
     * (submitted) each carry a 100 level course; 300 level student 2 carries
     * a 200 level course.
     *
     * @param  Collection<string, Collection<int, Student>>  $students
     */
    private function createCourseLists(Collection $students, AcademicSession $session, User $admin): void
    {
        foreach ($students as $key => $group) {
            [, $levelCode] = explode('|', $key);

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
                    $submission->approve($admin);
                }

                if ($status === 'rejected') {
                    $submission->reject($admin, 'Your list is missing the required departmental electives. Please review your courses and resubmit.');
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
     * A few manually-recorded assessments (the results workflow's non-CBT
     * side): an open CA with marks, a finalized CA with marks, and an open CA
     * with no marks yet. Recorded by the Exam Officer.
     */
    private function createManualAssessments(School $school, AcademicSession $session, User $examOfficer): void
    {
        $this->assessment($school, $session, 'CSC101', 'CA 1', 20, false, [14, 17, 11], $examOfficer);
        $this->assessment($school, $session, 'MTH201', 'CA 1', 20, true, [16, 12, 18], $examOfficer);
        $this->assessment($school, $session, 'PHY101', 'CA 1', 20, false, [], $examOfficer);
    }

    /**
     * @param  array<int, int>  $scores  one per approved student, in matric order
     */
    private function assessment(School $school, AcademicSession $session, string $courseCode, string $title, int $max, bool $finalized, array $scores, User $recordedBy): void
    {
        $course = Course::query()->where('school_id', $school->id)->where('code', $courseCode)->firstOrFail();

        $assessment = Assessment::create([
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'title' => $title,
            'type' => Assessment::TYPE_TEST,
            'max_score' => $max,
            'status' => Assessment::STATUS_OPEN,
            'created_by' => $recordedBy->id,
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
                'recorded_by' => $recordedBy->id,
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
            ['Student', '/student', 'csc.200.01@ ... eee.400.05@ '.self::STUDENT_DOMAIN],
        ]);
    }
}
