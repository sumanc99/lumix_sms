<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Makes sure every department has two lecturers, then assigns lecturers to
 * every course that has none in the school's current session:
 *
 *  - department courses go to that department's lecturers, spread evenly
 *    (with a second lecturer on every fourth course),
 *  - faculty electives go to a lecturer from one of the departments that may
 *    take them,
 *  - school-wide electives go to two lecturers from around the school.
 *
 * Lecturers are only ever taken from, and assigned within, their own school.
 * Existing lecturers and assignments are kept, so it is safe to re-run. All
 * created accounts use the password "password". Run CourseSeeder and
 * AcademicSessionSeeder first.
 */
class LecturerSeeder extends Seeder
{
    private const LECTURERS_PER_DEPARTMENT = 2;

    public function run(): void
    {
        $role = Role::firstOrCreate(['name' => 'Lecturer']);

        School::query()->each(function (School $school) use ($role): void {
            $session = AcademicSession::currentFor($school->id);

            $school->departments()->orderBy('id')->each(fn (Department $department) => $this->ensureLecturers($school, $department, $role));

            if ($session) {
                $this->assignCourses($school);
            }
        });
    }

    private function ensureLecturers(School $school, Department $department, Role $role): void
    {
        $existing = $this->lecturersOf($department)->count();
        $code = Str::lower(Str::substr(preg_replace('/[^A-Za-z]/', '', $department->code ?: $department->name), 0, 3));

        for ($n = $existing + 1; $n <= self::LECTURERS_PER_DEPARTMENT; $n++) {
            $email = "lecturer-{$code}-{$n}-s{$school->id}@".Str::slug($school->name).'.test';

            $lecturer = User::query()->where('email', $email)->first() ?? User::factory()->staff()->create([
                'school_id' => $school->id,
                'department_id' => $department->id,
                'email' => $email,
            ]);

            $lecturer->roles()->syncWithoutDetaching([$role->id]);
        }
    }

    private function assignCourses(School $school): void
    {
        $session = AcademicSession::currentFor($school->id);
        $courses = Course::query()->where('school_id', $school->id)->orderBy('code')->get();
        $unassigned = fn (Course $course): bool => ! $course->lecturersForSession($session)->exists();

        $departmentCourses = $courses->whereNotNull('department_id')->groupBy('department_id');

        foreach ($departmentCourses as $departmentId => $group) {
            $lecturers = $this->lecturersOf(Department::query()->findOrFail($departmentId));

            $group->values()->each(function (Course $course, int $index) use ($lecturers, $unassigned): void {
                if ($lecturers->isEmpty() || ! $unassigned($course)) {
                    return;
                }

                $ids = [$lecturers[$index % $lecturers->count()]->id];

                if ($lecturers->count() > 1 && $index % 4 === 3) {
                    $ids[] = $lecturers[($index + 1) % $lecturers->count()]->id;
                }

                $course->assignLecturers($ids);
            });
        }

        $courses->filter(fn (Course $course): bool => $course->scope === Course::SCOPE_FACULTY)
            ->values()
            ->each(function (Course $course, int $index) use ($unassigned): void {
                $pool = $this->lecturersIn($course->eligibleDepartments()->pluck('departments.id')->all(), $course->school_id);

                if ($pool->isNotEmpty() && $unassigned($course)) {
                    $course->assignLecturers([$pool[$index % $pool->count()]->id]);
                }
            });

        $schoolPool = $this->lecturersIn(null, $school->id);

        $courses->filter(fn (Course $course): bool => $course->scope === Course::SCOPE_SCHOOL)
            ->values()
            ->each(function (Course $course, int $index) use ($schoolPool, $unassigned): void {
                if ($schoolPool->count() < 2 || ! $unassigned($course)) {
                    return;
                }

                // two lecturers from different parts of the school
                $first = ($index * 7) % $schoolPool->count();
                $second = ($first + intdiv($schoolPool->count(), 2)) % $schoolPool->count();

                $course->assignLecturers([$schoolPool[$first]->id, $schoolPool[$second]->id]);
            });
    }

    /**
     * @return Collection<int, User>
     */
    private function lecturersOf(Department $department): Collection
    {
        return $this->lecturersIn([$department->id], $department->school_id);
    }

    /**
     * Lecturers of a school, optionally limited to some departments.
     *
     * @param  array<int, int>|null  $departmentIds
     * @return Collection<int, User>
     */
    private function lecturersIn(?array $departmentIds, int $schoolId): Collection
    {
        return User::query()
            ->where('school_id', $schoolId)
            ->whereNotNull('department_id')
            ->when($departmentIds !== null, fn (Builder $query) => $query->whereIn('department_id', $departmentIds))
            ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'Lecturer'))
            ->orderBy('id')
            ->get()
            ->values();
    }
}
