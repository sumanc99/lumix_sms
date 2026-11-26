<?php

namespace App\Models;

use App\Observers\StudentObserver;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\Rules\Unique;

#[ObservedBy(StudentObserver::class)]
class Student extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    public const ACTIVE = 'active';

    public const GRADUATED = 'graduated';

    public const WITHDRAWN = 'withdrawn';

    /**
     * Whether a student is still studying, keyed by the value stored on
     * academic_status. Only active students get core courses allocated.
     */
    public const ACADEMIC_STATUSES = [
        self::ACTIVE => 'Active',
        self::GRADUATED => 'Graduated',
        self::WITHDRAWN => 'Withdrawn',
    ];

    /**
     * Why the next level change is made, written to its level-history row
     * (with promotionDecisionId when a promotion makes it). Not stored on the
     * student; cleared once the row is written.
     */
    public ?string $levelChangeReason = null;

    public ?int $levelChangePromotionDecisionId = null;

    protected $fillable = [
        'school_id', 'department_id', 'matric_number', 'name',
        'email', 'password', 'level', 'entry_level_code', 'entry_academic_year', 'academic_status',
    ];

    protected $attributes = [
        'academic_status' => self::ACTIVE,
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    protected static function booted(): void
    {
        // The faculty is always the department's faculty, so it is derived
        // here rather than accepted from input.
        static::saving(function (Student $student): void {
            if ($student->department_id !== null && ($student->isDirty('department_id') || $student->faculty_id === null)) {
                $student->faculty_id = Department::query()->whereKey($student->department_id)->value('faculty_id');
            }
        });

        // A new student placed on the first level of their department's path
        // is a new entrant: their entry level and year are that level and the
        // current session's year, unless given. Anyone else (e.g. direct
        // entry) is left for the Admin to fill in.
        static::creating(function (Student $student): void {
            if (blank($student->level) || $student->department_id === null) {
                return;
            }

            $firstLevel = Department::query()->whereKey($student->department_id)->first()?->progressionPath?->firstLevelCode();

            if ($firstLevel !== $student->level) {
                return;
            }

            if (blank($student->entry_level_code)) {
                $student->entry_level_code = $student->level;
            }

            if (blank($student->entry_academic_year)) {
                $student->entry_academic_year = AcademicSession::currentFor($student->school_id)?->academic_year;
            }
        });
    }

    /**
     * Narrows a "unique matric_number" rule to one school + faculty + department.
     * The faculty comes from the department, never from request input.
     */
    public static function scopeMatricNumberRule(Unique $rule, int|string|null $schoolId, int|string|null $departmentId): Unique
    {
        return $rule
            ->where('school_id', $schoolId)
            ->where('faculty_id', Department::query()->whereKey($departmentId)->value('faculty_id'))
            ->where('department_id', $departmentId);
    }

    /**
     * "2023/2024": two consecutive years, the same way sessions write their
     * academic year.
     */
    public static function isAcademicYear(string $value): bool
    {
        if (! preg_match('/^(\d{4})\/(\d{4})$/', $value, $years)) {
            return false;
        }

        return (int) $years[2] === (int) $years[1] + 1;
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function openingBalance(): HasOne
    {
        return $this->hasOne(OpeningBalance::class);
    }

    public function levelHistories(): HasMany
    {
        return $this->hasMany(StudentLevelHistory::class);
    }

    public function isActive(): bool
    {
        return $this->academic_status === self::ACTIVE;
    }

    /**
     * Compiled results, promotion decisions or score adjustments record this
     * student, so the record must be kept (the database refuses to delete it).
     */
    public function hasResults(): bool
    {
        return SemesterResult::query()->where('student_id', $this->id)->exists()
            || PromotionDecision::query()->where('student_id', $this->id)->exists()
            || ScoreAdjustment::query()->where('student_id', $this->id)->exists();
    }

    public function courseRegistrations(): HasMany
    {
        return $this->hasMany(CourseRegistration::class);
    }

    public function courseRegistrationSubmissions(): HasMany
    {
        return $this->hasMany(CourseRegistrationSubmission::class);
    }

    public function cbtAttempts(): HasMany
    {
        return $this->hasMany(CbtAttempt::class);
    }

    /**
     * A student may be used only while their school is active.
     */
    public function hasActiveAccount(): bool
    {
        return $this->school?->is_active !== false;
    }

    /**
     * Adds the programme types of the student's level and department as
     * level_programme_type and department_programme_type, so lists can show
     * hasProgrammeMismatch() without a query per row.
     *
     * @param  Builder<Student>  $query
     */
    public function scopeWithProgrammeTypes(Builder $query): void
    {
        $query->addSelect([
            'level_programme_type' => Level::query()
                ->select('programme_type')
                ->whereColumn('levels.school_id', 'students.school_id')
                ->whereColumn('levels.code', 'students.level')
                ->limit(1),
            'department_programme_type' => Department::query()
                ->select('programme_type')
                ->whereColumn('departments.id', 'students.department_id')
                ->limit(1),
        ]);
    }

    /**
     * Students whose level is typed for one programme while their department
     * is in the other. Only a warning: nothing is blocked because of it.
     *
     * @param  Builder<Student>  $query
     */
    public function scopeWithProgrammeMismatch(Builder $query): void
    {
        $query->whereExists(fn (QueryBuilder $mismatch) => $mismatch
            ->selectRaw('1')
            ->from('levels')
            ->crossJoin('departments')
            ->whereColumn('levels.school_id', 'students.school_id')
            ->whereColumn('levels.code', 'students.level')
            ->whereColumn('departments.id', 'students.department_id')
            ->whereColumn('levels.programme_type', '<>', 'departments.programme_type'));
    }

    /**
     * True when both the level and the department have a programme type and
     * they differ. Uses the values added by withProgrammeTypes() when present.
     */
    public function hasProgrammeMismatch(): bool
    {
        $levelType = array_key_exists('level_programme_type', $this->attributes)
            ? $this->attributes['level_programme_type']
            : Level::query()->where('school_id', $this->school_id)->where('code', $this->level)->value('programme_type');

        $departmentType = array_key_exists('department_programme_type', $this->attributes)
            ? $this->attributes['department_programme_type']
            : Department::query()->whereKey($this->department_id)->value('programme_type');

        return filled($levelType) && filled($departmentType) && $levelType !== $departmentType;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'student' && $this->hasActiveAccount();
    }
}
