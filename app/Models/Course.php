<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected $fillable = [
        'school_id',
        'faculty_id',
        'department_id',
        'programme_type',
        'level_code',
        'semester',
        'code',
        'title',
        'credit_units',
        'is_elective',
        'is_cbt',
    ];

    /**
     * A course's programme section, keyed by the value stored on programme_type.
     */
    public const PROGRAMME_TYPES = [
        'degree' => 'Degree',
        'diploma' => 'Diploma',
    ];

    protected $casts = [
        'is_elective' => 'boolean',
        'is_cbt' => 'boolean',
    ];

    public const SCOPE_DEPARTMENT = 'department';

    public const SCOPE_FACULTY = 'faculty';

    protected static function booted(): void
    {
        static::saving(function (Course $course): void {
            if ($course->department_id !== null) {
                // a department course's faculty and programme are always its department's
                $department = Department::query()->whereKey($course->department_id)->first(['faculty_id', 'programme_type']);
                $course->faculty_id = $department?->faculty_id;
                $course->programme_type = $department?->programme_type;
            } else {
                // a faculty elective's programme is always its faculty's
                $course->is_elective = true;
                $course->programme_type = Faculty::query()->whereKey($course->faculty_id)->value('programme_type');
            }
        });
    }

    /**
     * Which kind of course this is: owned by one department, or an elective
     * shared inside one faculty.
     */
    protected function scope(): Attribute
    {
        return Attribute::get(fn (): string => $this->department_id !== null ? self::SCOPE_DEPARTMENT : self::SCOPE_FACULTY);
    }

    /**
     * @param  Builder<Course>  $query
     */
    public function scopeDepartmentCourses(Builder $query): void
    {
        $query->whereNotNull('department_id');
    }

    /**
     * @param  Builder<Course>  $query
     */
    public function scopeFacultyElectives(Builder $query): void
    {
        $query->whereNull('department_id')->whereNotNull('faculty_id');
    }

    /**
     * Courses a department's students may take: department courses (any
     * department, as before) and faculty electives that list the department.
     *
     * @param  Builder<Course>  $query
     */
    public function scopeAvailableToDepartment(Builder $query, int $departmentId): void
    {
        $listsDepartment = fn (Builder $eligible) => $eligible->where('departments.id', $departmentId);
        $programmeType = Department::query()->whereKey($departmentId)->value('programme_type');

        $query
            // never cross programme sections, however a course is scoped
            ->where('programme_type', $programmeType)
            ->where(fn (Builder $query) => $query
                ->whereNotNull('department_id')
                ->orWhere(fn (Builder $query) => $query->facultyElectives()->whereHas('eligibleDepartments', $listsDepartment)));
    }

    /**
     * Adds the programme type of the course's level as level_programme_type,
     * so lists can show hasProgrammeMismatch() without a query per row.
     *
     * @param  Builder<Course>  $query
     */
    public function scopeWithLevelProgrammeType(Builder $query): void
    {
        $query->addSelect([
            'level_programme_type' => Level::query()
                ->select('programme_type')
                ->whereColumn('levels.school_id', 'courses.school_id')
                ->whereColumn('levels.code', 'courses.level_code')
                ->limit(1),
        ]);
    }

    /**
     * Courses whose level is typed for one programme while the course belongs
     * to the other. Only a warning: nothing is blocked because of it.
     *
     * @param  Builder<Course>  $query
     */
    public function scopeWithProgrammeMismatch(Builder $query): void
    {
        $query->whereExists(fn (QueryBuilder $mismatch) => $mismatch
            ->selectRaw('1')
            ->from('levels')
            ->whereColumn('levels.school_id', 'courses.school_id')
            ->whereColumn('levels.code', 'courses.level_code')
            ->whereColumn('levels.programme_type', '<>', 'courses.programme_type'));
    }

    /**
     * True when both the course and its level have a programme type and they
     * differ. Uses the value added by withLevelProgrammeType() when present.
     */
    public function hasProgrammeMismatch(): bool
    {
        $levelType = array_key_exists('level_programme_type', $this->attributes)
            ? $this->attributes['level_programme_type']
            : Level::query()->where('school_id', $this->school_id)->where('code', $this->level_code)->value('programme_type');

        return filled($levelType) && filled($this->programme_type) && $levelType !== $this->programme_type;
    }

    /**
     * The equivalence group this course is in, if any (at most one).
     */
    public function equivalenceGroups(): BelongsToMany
    {
        return $this->belongsToMany(CourseEquivalenceGroup::class, 'course_equivalence_group_members')->withPivot('school_id');
    }

    /**
     * What identifies "the same course" across a student's record: its
     * equivalence group if it is in one, otherwise the course itself.
     */
    public function repeatKey(): string
    {
        $groupId = $this->equivalenceGroups()->value('course_equivalence_groups.id');

        return $groupId !== null ? "group:{$groupId}" : "course:{$this->id}";
    }

    /**
     * The departments allowed to take a shared elective.
     */
    public function eligibleDepartments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'course_department')
            ->withPivot('school_id')
            ->withTimestamps();
    }

    /**
     * Replaces the eligible departments of a faculty elective. They must be
     * departments of this course's school and faculty; a department course
     * has no eligibility list.
     *
     * @param  array<int, int|string>  $departmentIds
     */
    public function setEligibleDepartments(array $departmentIds): void
    {
        if ($this->scope === self::SCOPE_DEPARTMENT) {
            throw new DomainException('A department course belongs to its own department; it has no eligible-department list.');
        }

        $valid = Department::query()
            ->where('school_id', $this->school_id)
            ->where('faculty_id', $this->faculty_id)
            ->whereIn('id', $departmentIds)
            ->pluck('id');

        if ($valid->count() !== count(array_unique($departmentIds))) {
            throw new DomainException('Every eligible department must belong to this course\'s school and faculty.');
        }

        $this->eligibleDepartments()->syncWithPivotValues($valid->all(), ['school_id' => $this->school_id]);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(CourseRegistration::class);
    }

    public function cbtTests(): HasMany
    {
        return $this->hasMany(CbtTest::class);
    }
}
