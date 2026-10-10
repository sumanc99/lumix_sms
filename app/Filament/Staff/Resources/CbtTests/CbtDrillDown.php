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
 * courses and CBTs of the user's own school (every course is reachable - an
 * Admin or Exam Officer may write a CBT for any of them). Every id in a URL
 * is checked against those courses, so nothing outside the user's school can
 * be opened.
 *
 * Shared electives belong to no department; they are grouped under the key "~".
 */
class CbtDrillDown
{
    public const SHARED = '~';

    /**
     * @param  Builder<Course>  $courses  the courses the user may reach
     * @param  Builder<CbtTest>  $cbts  the CBTs the user may see
     */
    public function __construct(protected Builder $courses, protected Builder $cbts) {}

    /**
     * @return Collection<int, array{department: Department|null, key: string, courses: int}>
     */
    public function departments(): Collection
    {
        $counts = (clone $this->courses)->reorder()->selectRaw('department_id as k, count(*) as total')->groupBy('department_id')->pluck('total', 'k');

        $rows = Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->whereIn('id', $counts->keys()->filter())
            ->orderBy('name')
            ->get()
            ->map(fn (Department $department): array => [
                'department' => $department,
                'key' => (string) $department->id,
                'courses' => (int) $counts[$department->id],
            ]);

        if ($counts->has('')) {
            $rows->push(['department' => null, 'key' => self::SHARED, 'courses' => (int) $counts['']]);
        }

        return $rows->values();
    }

    /**
     * @return Collection<int, array{code: string|null, label: string, courses: int}>
     */
    public function levels(?Department $department): Collection
    {
        $counts = $this->inDepartment(clone $this->courses, $department)->reorder()->selectRaw('level_code as k, count(*) as total')->groupBy('level_code')->pluck('total', 'k');

        $names = Level::optionsForSchool(auth()->user()->school_id);
        $rows = collect($names)
            ->filter(fn (string $label, string $code): bool => $counts->has($code))
            ->map(fn (string $label, string $code): array => ['code' => $code, 'label' => $label, 'courses' => (int) $counts[$code]]);

        foreach ($counts->except(array_merge(array_keys($names), [''])) as $code => $total) {
            $rows->put((string) $code, ['code' => (string) $code, 'label' => (string) $code, 'courses' => (int) $total]);
        }

        if ($counts->has('')) {
            $rows->put('', ['code' => null, 'label' => 'No level set', 'courses' => (int) $counts['']]);
        }

        return $rows->values();
    }

    /**
     * @return Collection<int, array{course: Course, cbts: int}>
     */
    public function courses(?Department $department, string $levelCode): Collection
    {
        $courses = $this->inLevel($this->inDepartment(clone $this->courses, $department), $levelCode)->orderBy('code')->get();

        $counts = (clone $this->cbts)->reorder()
            ->whereIn('cbt_tests.course_id', $courses->pluck('id'))
            ->selectRaw('course_id, count(*) as total')
            ->groupBy('course_id')
            ->get()
            ->keyBy('course_id');

        return $courses->map(fn (Course $course): array => [
            'course' => $course,
            'cbts' => (int) ($counts[$course->id]->total ?? 0),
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
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    protected function inLevel(Builder $query, string $levelCode): Builder
    {
        return $levelCode === '' || $levelCode === self::SHARED
            ? $query->where(fn (Builder $query) => $query->whereNull('level_code')->orWhere('level_code', ''))
            : $query->where('level_code', $levelCode);
    }
}
