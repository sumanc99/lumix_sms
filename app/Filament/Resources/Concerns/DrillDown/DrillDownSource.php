<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Feeds the Faculty -> Department -> Level drill-down for a resource. It is
 * built from the resource's already-scoped query, so every step only ever
 * offers (and every id is only ever accepted for) records this user may see.
 */
abstract class DrillDownSource
{
    /** URL placeholder for records that have no level. */
    public const NO_LEVEL = '~';

    /**
     * @param  Builder<*>  $scope  the resource's visibility-scoped query (no extra selects or joins)
     * @param  int|null  $fixedDepartmentId  set for users who work in one department (an HOD) so the Faculty and Department steps are skipped
     */
    public function __construct(protected Builder $scope, protected ?int $fixedDepartmentId = null) {}

    public function fixedDepartmentId(): ?int
    {
        return $this->fixedDepartmentId;
    }

    /**
     * SQL expressions for a record's faculty, department and level. They are
     * plain columns or correlated sub-selects, never joins, so they cannot
     * clash with the columns of the resource's own query.
     */
    abstract protected function facultyKey(): string;

    abstract protected function departmentKey(): string;

    abstract protected function levelKey(): string;

    /**
     * SQL that is 1 for records needing attention (e.g. awaiting approval), else 0.
     */
    protected function attentionExpression(): ?string
    {
        return null;
    }

    /**
     * Narrows the resource's table query to one department and level.
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    abstract public function narrow(Builder $query, int $departmentId, string $levelCode): Builder;

    /**
     * @return Collection<int, array{faculty: Faculty, count: int, attention: int}>
     */
    public function faculties(): Collection
    {
        $groups = $this->grouped($this->facultyKey());

        return Faculty::query()
            ->where('school_id', $this->schoolId())
            ->whereIn('id', $groups->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (Faculty $faculty): array => ['faculty' => $faculty] + $groups[$faculty->getKey()]);
    }

    /**
     * @return Collection<int, array{department: Department, count: int, attention: int}>
     */
    public function departments(int $facultyId): Collection
    {
        $groups = $this->grouped(
            $this->departmentKey(),
            fn (Builder $query) => $query->whereRaw($this->facultyKey().' = ?', [$facultyId]),
        );

        return Department::query()
            ->where('school_id', $this->schoolId())
            ->whereIn('id', $groups->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (Department $department): array => ['department' => $department] + $groups[$department->getKey()]);
    }

    /**
     * @return Collection<int, array{code: string|null, label: string, count: int, attention: int}>
     */
    public function levels(int $departmentId): Collection
    {
        $groups = $this->grouped(
            $this->levelKey(),
            fn (Builder $query) => $query->whereRaw($this->departmentKey().' = ?', [$departmentId]),
        );

        $names = Level::optionsForSchool($this->schoolId());

        $rows = collect($names)
            ->filter(fn (string $label, string $code): bool => $groups->has($code))
            ->map(fn (string $label, string $code): array => ['code' => $code, 'label' => $label] + $groups[$code]);

        foreach ($groups->except(array_merge(array_keys($names), [''])) as $code => $group) {
            $rows->put((string) $code, ['code' => (string) $code, 'label' => (string) $code] + $group);
        }

        if ($groups->has('')) {
            $rows->put('', ['code' => null, 'label' => 'No level set'] + $groups['']);
        }

        return $rows->values();
    }

    public function levelName(string $levelCode): string
    {
        if ($levelCode === self::NO_LEVEL) {
            return 'No level set';
        }

        return Level::optionsForSchool($this->schoolId())[$levelCode] ?? $levelCode;
    }

    /**
     * A faculty of the user's school that has records they may see, else a 404.
     */
    public function resolveFaculty(int|string $id): Faculty
    {
        $faculty = Faculty::query()->where('school_id', $this->schoolId())->findOrFail($id);

        $ownFaculty = $this->fixedDepartmentId !== null
            && Department::query()->whereKey($this->fixedDepartmentId)->value('faculty_id') === $faculty->getKey();

        abort_unless($ownFaculty || $this->grouped($this->facultyKey())->has($faculty->getKey()), 404);

        return $faculty;
    }

    /**
     * A department of the user's school that has records they may see (an
     * HOD's own department is always allowed), else a 404.
     */
    public function resolveDepartment(int|string $id): Department
    {
        $department = Department::query()->where('school_id', $this->schoolId())->findOrFail($id);

        abort_unless(
            $department->getKey() === $this->fixedDepartmentId || $this->grouped($this->departmentKey())->has($department->getKey()),
            404,
        );

        return $department;
    }

    /**
     * @param  (callable(Builder<*>): mixed)|null  $where
     * @return Collection<int|string, array{count: int, attention: int}>
     */
    protected function grouped(string $key, ?callable $where = null): Collection
    {
        $query = (clone $this->scope)->reorder();

        if ($where) {
            $where($query);
        }

        $attention = $this->attentionExpression();

        // The key is often a correlated subquery. MySQL's strict GROUP BY cannot match such an
        // expression to the grouped one, so it is computed in an inner query and grouped as a
        // plain column of that derived table (this form works on SQLite, PostgreSQL and MySQL).
        $rows = $query->selectRaw("{$key} as group_key".($attention ? ", ({$attention}) as attention_flag" : ''));

        return DB::query()
            ->fromSub($rows, 'drill_rows')
            ->selectRaw('group_key, count(*) as total'.($attention ? ', sum(attention_flag) as attention' : ''))
            ->groupBy('group_key')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (string) $row->group_key === '' ? '' : $row->group_key => [
                    'count' => (int) $row->total,
                    'attention' => (int) ($row->attention ?? 0),
                ],
            ]);
    }

    protected function schoolId(): ?int
    {
        return auth()->user()->school_id;
    }
}
