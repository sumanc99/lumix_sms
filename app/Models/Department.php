<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rules\Unique;

class Department extends Model
{
    use HasFactory;

    /**
     * A department's programme, keyed by the value stored on programme_type.
     */
    public const PROGRAMME_TYPES = [
        'degree' => 'Degree',
        'diploma' => 'Diploma',
    ];

    public const PATH_PROGRAMME_MISMATCH_MESSAGE = 'A department can only follow a path of its own programme (Degree or Diploma).';

    protected $fillable = ['school_id', 'faculty_id', 'name', 'code', 'programme_type', 'progression_path_id'];

    protected static function booted(): void
    {
        // a Degree department never follows a Diploma path, or the reverse
        static::saving(function (Department $department): void {
            if ($department->progression_path_id === null) {
                return;
            }

            $path = ProgressionPath::query()
                ->where('school_id', $department->school_id)
                ->whereKey($department->progression_path_id)
                ->first(['programme_type']);

            if ($path === null || $path->programme_type !== $department->programme_type) {
                throw new DomainException(self::PATH_PROGRAMME_MISMATCH_MESSAGE);
            }
        });
    }

    /**
     * A department's name only has to be unique within its own school and
     * programme, so "Computer Science" can exist as both a Degree and a
     * Diploma department.
     */
    public static function scopeNameUniqueRule(Unique $rule, int|string|null $schoolId, ?string $programmeType): Unique
    {
        return $rule
            ->where('school_id', $schoolId)
            ->where('programme_type', $programmeType);
    }

    /**
     * "Computer Science (Degree)" — lets a department be told apart from a
     * same-named one that teaches the other programme, wherever it's picked
     * from a list.
     */
    public function labelWithProgramme(): string
    {
        return "{$this->name} (".(self::PROGRAMME_TYPES[$this->programme_type] ?? 'No programme set').')';
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function progressionPath(): BelongsTo
    {
        return $this->belongsTo(ProgressionPath::class);
    }

    // staffs
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    /**
     * Student headcount per academic level for this department, restricted to
     * the given school. Every known level is listed (even with zero students),
     * followed by any unrecognised stored levels, then students without a level.
     *
     * @return Collection<int, array{code: string|null, label: string, count: int}>
     */
    public function studentCountsByLevel(int $schoolId): Collection
    {
        $counts = $this->students()
            ->where('school_id', $schoolId)
            ->selectRaw('level, count(*) as total')
            ->groupBy('level')
            ->pluck('total', 'level');

        $levels = Level::optionsForSchool($schoolId);

        $rows = collect($levels)
            ->map(fn (string $label, string $level): array => [
                'code' => $level,
                'label' => $label,
                'count' => (int) ($counts[$level] ?? 0),
            ]);

        foreach ($counts->except(array_merge(array_keys($levels), [''])) as $level => $total) {
            $rows->put((string) $level, ['code' => (string) $level, 'label' => (string) $level, 'count' => (int) $total]);
        }

        if (($counts[''] ?? 0) > 0) {
            $rows->put('', ['code' => null, 'label' => 'No level set', 'count' => (int) $counts['']]);
        }

        return $rows->values();
    }
}
