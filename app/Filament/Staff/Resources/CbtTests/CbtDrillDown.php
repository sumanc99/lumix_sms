<?php

namespace App\Filament\Staff\Resources\CbtTests;

use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Level;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Department -> Level -> Course -> CBT navigation. It is built from the
 * courses the user may reach (a lecturer's own courses, or for an Exam
 * Officer the school's courses that have submitted CBTs), so a lecturer can
 * reach a course with no CBT yet in order to write the first one. Every id in
 * a URL is checked against those courses, so nothing outside the user's
 * authorization (or their school) can be opened.
 *
 * Shared electives belong to no department; they are grouped under the key "~".
 */
class CbtDrillDown
{
    public const SHARED = '~';

    private const COURSE_DEPARTMENT = '(select department_id from courses where courses.id = cbt_tests.course_id)';

    /**
     * @param  Builder<Course>  $courses  the courses the user may reach
     * @param  Builder<CbtTest>  $cbts  the CBTs the user may see
     */
    public function __construct(protected Builder $courses, protected Builder $cbts) {}

    /**
     * @return Collection<int, array{department: Department|null, key: string, courses: int, pending: int}>
     */
    public function departments(): Collection
    {
        $counts = (clone $this->courses)->reorder()->selectRaw('department_id as k, count(*) as total')->groupBy('department_id')->pluck('total', 'k');
        $pending = $this->pending('department_id');

        $rows = Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->whereIn('id', $counts->keys()->filter())
            ->orderBy('name')
            ->get()
            ->map(fn (Department $department): array => [
                'department' => $department,
                'key' => (string) $department->id,
                'courses' => (int) $counts[$department->id],
                'pending' => (int) ($pending[$department->id] ?? 0),
            ]);

        if ($counts->has('')) {
            $rows->push(['department' => null, 'key' => self::SHARED, 'courses' => (int) $counts[''], 'pending' => (int) ($pending[''] ?? 0)]);
        }

        return $rows->values();
    }

    /**
     * @return Collection<int, array{code: string|null, label: string, courses: int, pending: int}>
     */
    public function levels(?Department $department): Collection
    {
        $counts = $this->inDepartment(clone $this->courses, $department)->reorder()->selectRaw('level_code as k, count(*) as total')->groupBy('level_code')->pluck('total', 'k');

        $pendingQuery = $this->inDepartmentCbts(clone $this->cbts, $department)->reorder()->where('cbt_tests.status', CbtTest::PENDING_REVIEW);
        $pending = $pendingQuery
            ->join('courses as course_lookup', 'course_lookup.id', '=', 'cbt_tests.course_id')
            ->selectRaw('course_lookup.level_code as k, count(*) as total')
            ->groupBy('course_lookup.level_code')
            ->pluck('total', 'k');

        $names = Level::optionsForSchool(auth()->user()->school_id);
        $rows = collect($names)
            ->filter(fn (string $label, string $code): bool => $counts->has($code))
            ->map(fn (string $label, string $code): array => ['code' => $code, 'label' => $label, 'courses' => (int) $counts[$code], 'pending' => (int) ($pending[$code] ?? 0)]);

        foreach ($counts->except(array_merge(array_keys($names), [''])) as $code => $total) {
            $rows->put((string) $code, ['code' => (string) $code, 'label' => (string) $code, 'courses' => (int) $total, 'pending' => (int) ($pending[$code] ?? 0)]);
        }

        if ($counts->has('')) {
            $rows->put('', ['code' => null, 'label' => 'No level set', 'courses' => (int) $counts[''], 'pending' => (int) ($pending[''] ?? 0)]);
        }

        return $rows->values();
    }

    /**
     * @return Collection<int, array{course: Course, cbts: int, pending: int}>
     */
    public function courses(?Department $department, string $levelCode): Collection
    {
        $courses = $this->inLevel($this->inDepartment(clone $this->courses, $department), $levelCode)->orderBy('code')->get();

        $counts = (clone $this->cbts)->reorder()
            ->whereIn('cbt_tests.course_id', $courses->pluck('id'))
            ->selectRaw("course_id, count(*) as total, sum(case when cbt_tests.status = 'pending_review' then 1 else 0 end) as pending")
            ->groupBy('course_id')
            ->get()
            ->keyBy('course_id');

        return $courses->map(fn (Course $course): array => [
            'course' => $course,
            'cbts' => (int) ($counts[$course->id]->total ?? 0),
            'pending' => (int) ($counts[$course->id]->pending ?? 0),
        ]);
    }

    /**
     * The department for a URL key, or null for shared electives; a 404 when
     * the user has no course there.
     */
    public function resolveDepartment(int|string $key): ?Department
    {
        if ((string) $key === self::SHARED) {
            abort_unless((clone $this->courses)->whereNull('department_id')->exists(), 404);

            return null;
        }

        $department = Department::query()->where('school_id', auth()->user()->school_id)->findOrFail($key);

        abort_unless((clone $this->courses)->where('department_id', $department->id)->exists(), 404);

        return $department;
    }

    public function resolveCourse(int|string $id): Course
    {
        return (clone $this->courses)->with(['department', 'faculty'])->findOrFail($id);
    }

    public function levelName(?string $code): string
    {
        return $code === null || $code === '' ? 'No level set' : (Level::optionsForSchool(auth()->user()->school_id)[$code] ?? $code);
    }

    /**
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    protected function inDepartment(Builder $query, ?Department $department): Builder
    {
        return $department ? $query->where('department_id', $department->id) : $query->whereNull('department_id');
    }

    /**
     * @param  Builder<CbtTest>  $query
     * @return Builder<CbtTest>
     */
    protected function inDepartmentCbts(Builder $query, ?Department $department): Builder
    {
        return $department
            ? $query->whereRaw(self::COURSE_DEPARTMENT.' = ?', [$department->id])
            : $query->whereRaw(self::COURSE_DEPARTMENT.' is null');
    }

    /**
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    protected function inLevel(Builder $query, string $levelCode): Builder
    {
        return $levelCode === '' || $levelCode === self::SHARED
            ? $query->where(fn (Builder $query) => $query->whereNull('level_code')->orWhere('level_code', ''))
            : $query->where('level_code', $levelCode);
    }

    /**
     * Pending CBTs counted per a column of their course. The course is joined (not
     * read through a subquery) so the grouped column is a real one, which is what
     * MySQL's strict GROUP BY requires.
     *
     * @param  'department_id'|'level_code'  $column
     * @return Collection<int|string, int>
     */
    protected function pending(string $column): Collection
    {
        return (clone $this->cbts)->reorder()
            ->where('cbt_tests.status', CbtTest::PENDING_REVIEW)
            ->join('courses as course_lookup', 'course_lookup.id', '=', 'cbt_tests.course_id')
            ->selectRaw("course_lookup.{$column} as k, count(*) as total")
            ->groupBy("course_lookup.{$column}")
            ->pluck('total', 'k');
    }
}
