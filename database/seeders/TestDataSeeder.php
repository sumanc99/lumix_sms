<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Populates the app with realistic, hierarchically-consistent test data:
 * 3 schools, each with 3 faculties, each with 3 departments, each with
 * 20 students, plus 1 Admin and 1 Exam Officer per school.
 *
 * Every record is keyed on a deterministic, human-readable identifier
 * (slug, matric number, email, etc.) and looked up before it is created,
 * so re-running this seeder never produces duplicates.
 *
 * All seeded staff/student accounts share the password "password".
 */
class TestDataSeeder extends Seeder
{
    private const SCHOOLS = [
        'Crestwood University',
        'Northfield Polytechnic',
        'Lakeside College',
    ];

    /**
     * Faculty name => [department name => department code].
     *
     * The same faculty/department structure is reused under every school -
     * faculty and department names are only unique per school, not globally,
     * so this is not a conflict.
     *
     * @var array<string, array<string, string>>
     */
    private const FACULTIES = [
        'Faculty of Science' => [
            'Computer Science' => 'CSC',
            'Mathematics' => 'MTH',
            'Physics' => 'PHY',
        ],
        'Faculty of Engineering' => [
            'Civil Engineering' => 'CVE',
            'Mechanical Engineering' => 'MEE',
            'Electrical Engineering' => 'EEE',
        ],
        'Faculty of Arts' => [
            'History' => 'HIS',
            'English Language' => 'ENG',
            'Philosophy' => 'PHL',
        ],
    ];

    private const STUDENTS_PER_DEPARTMENT = 20;

    public function run(): void
    {
        foreach (self::SCHOOLS as $schoolIndex => $schoolName) {
            $school = $this->findOrCreateSchool($schoolName);
            LevelSeeder::seedSchool($school);

            foreach (self::FACULTIES as $facultyName => $departments) {
                $faculty = Faculty::firstOrCreate([
                    'school_id' => $school->id,
                    'name' => $facultyName,
                ]);

                foreach ($departments as $departmentName => $code) {
                    $department = Department::firstOrCreate(
                        [
                            'school_id' => $school->id,
                            'faculty_id' => $faculty->id,
                            'name' => $departmentName,
                        ],
                        ['code' => $code],
                    );

                    $this->findOrCreateStudents($school, $department, $code, $schoolIndex + 1);
                }
            }

            $this->findOrCreateStaff($school, UserRole::Admin, 'admin', $schoolIndex + 1);
            $this->findOrCreateStaff($school, UserRole::ExamOfficer, 'examofficer', $schoolIndex + 1);
        }
    }

    private function findOrCreateSchool(string $name): School
    {
        $slug = Str::slug($name);

        return School::firstOrCreate(
            ['slug' => $slug],
            School::factory()->make([
                'name' => $name,
                'slug' => $slug,
                'email' => "{$slug}@example.test",
            ])->toArray(),
        );
    }

    private function findOrCreateStudents(School $school, Department $department, string $departmentCode, int $schoolIndex): void
    {
        for ($sequence = 1; $sequence <= self::STUDENTS_PER_DEPARTMENT; $sequence++) {
            $matricNumber = sprintf('%s/%d/%03d', $departmentCode, $schoolIndex, $sequence);

            if (Student::query()->where('matric_number', $matricNumber)->exists()) {
                continue;
            }

            // Uses the factory (not firstOrCreate) so fields outside
            // Student's $fillable, like email_verified_at, are still set -
            // factories bypass mass-assignment guarding, firstOrCreate does not.
            Student::factory()->create([
                'school_id' => $school->id,
                'department_id' => $department->id,
                'matric_number' => $matricNumber,
                'email' => Str::slug($matricNumber).'@example.test',
                'level' => LevelSeeder::DEFAULT_LEVELS[($sequence - 1) % count(LevelSeeder::DEFAULT_LEVELS)]['code'],
            ]);
        }
    }

    private function findOrCreateStaff(School $school, UserRole $role, string $emailPrefix, int $schoolIndex, ?Department $department = null): User
    {
        $email = $emailPrefix.$schoolIndex.'@'.Str::slug($school->name).'.test';

        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            // Uses the factory (not firstOrCreate) so fields outside User's
            // $fillable, like email_verified_at, are still set - factories
            // bypass mass-assignment guarding, firstOrCreate does not.
            // Password is the factory default: "password".
            $user = User::factory()->staff()->create([
                'school_id' => $school->id,
                'department_id' => $department?->id,
                'email' => $email,
                'role' => $role,
            ]);
        } elseif ($user->role !== $role) {
            $user->update(['role' => $role]);
        }

        return $user;
    }
}
