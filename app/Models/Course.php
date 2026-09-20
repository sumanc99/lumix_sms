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

class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected $fillable = [
        'school_id',
        'faculty_id',
        'department_id',
        'level_code',
        'semester',
        'code',
        'title',
        'credit_units',
        'is_elective',
        'is_cbt',
    ];

    protected $casts = [
        'is_elective' => 'boolean',
        'is_cbt' => 'boolean',
    ];

    public const SCOPE_DEPARTMENT = 'department';

    public const SCOPE_FACULTY = 'faculty';

    public const SCOPE_SCHOOL = 'school';

    protected static function booted(): void
    {
        static::saving(function (Course $course): void {
            if ($course->department_id !== null) {
                // a department course's faculty is always its department's faculty
                $course->faculty_id = Department::query()->whereKey($course->department_id)->value('faculty_id');
            } else {
                // faculty-level and school-wide courses only exist as electives
                $course->is_elective = true;
            }
        });
    }

    /**
     * Which kind of course this is: owned by one department, an elective shared
     * inside one faculty, or an elective open across the whole school.
     */
    protected function scope(): Attribute
    {
        return Attribute::get(fn (): string => match (true) {
            $this->department_id !== null => self::SCOPE_DEPARTMENT,
            $this->faculty_id !== null => self::SCOPE_FACULTY,
            default => self::SCOPE_SCHOOL,
        });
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
     * @param  Builder<Course>  $query
     */
    public function scopeSchoolElectives(Builder $query): void
    {
        $query->whereNull('department_id')->whereNull('faculty_id');
    }

    /**
     * Courses a department's students may take: department courses (any
     * department, as before), faculty electives that list the department,
     * and school-wide electives that are open to everyone or list it.
     *
     * @param  Builder<Course>  $query
     */
    public function scopeAvailableToDepartment(Builder $query, int $departmentId): void
    {
        $listsDepartment = fn (Builder $eligible) => $eligible->where('departments.id', $departmentId);

        $query->where(fn (Builder $query) => $query
            ->whereNotNull('department_id')
            ->orWhere(fn (Builder $query) => $query->facultyElectives()->whereHas('eligibleDepartments', $listsDepartment))
            ->orWhere(fn (Builder $query) => $query->schoolElectives()
                ->where(fn (Builder $query) => $query->whereDoesntHave('eligibleDepartments')->orWhereHas('eligibleDepartments', $listsDepartment))));
    }

    /**
     * The departments allowed to take a shared elective. A school-wide
     * elective with none listed is open to every department of the school.
     */
    public function eligibleDepartments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'course_department')
            ->withPivot('school_id')
            ->withTimestamps();
    }

    /**
     * Replaces the eligible departments of a shared elective. They must be
     * departments of this course's school, and of its faculty for a faculty
     * elective; a department course has no eligibility list.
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
            ->when($this->scope === self::SCOPE_FACULTY, fn (Builder $query) => $query->where('faculty_id', $this->faculty_id))
            ->whereIn('id', $departmentIds)
            ->pluck('id');

        if ($valid->count() !== count(array_unique($departmentIds))) {
            throw new DomainException('Every eligible department must belong to this course\'s school'.($this->scope === self::SCOPE_FACULTY ? ' and faculty.' : '.'));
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

    /**
     * The lecturers of the school's current session. Assignments are kept per
     * session, so older sessions still show who taught them (see
     * lecturersForSession()).
     */
    public function lecturers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_user')
            ->withTimestamps()
            ->wherePivotIn('academic_session_id', AcademicSession::query()->where('is_current', true)->select('id'));
    }

    /**
     * The lecturers of one specific session; attach/sync on it stamps that session.
     */
    public function lecturersForSession(AcademicSession $session): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_user')
            ->withTimestamps()
            ->withPivotValue('academic_session_id', $session->id);
    }

    /**
     * Replaces the current session's lecturers. Only Lecturers of this
     * course's own school are accepted; anything else is ignored.
     *
     * @param  array<int, int|string>  $userIds
     */
    public function assignLecturers(array $userIds): void
    {
        $session = AcademicSession::currentFor($this->school_id);

        if (! $session) {
            throw new DomainException('There is no current academic session. Mark a session as current first.');
        }

        $validIds = User::query()
            ->where('school_id', $this->school_id)
            ->whereIn('id', $userIds)
            ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'Lecturer'))
            ->pluck('id')
            ->all();

        $this->lecturersForSession($session)->sync($validIds);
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
