<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Department extends Model
{
    use HasFactory;

    protected $fillable = ['school_id', 'faculty_id', 'name', 'code', 'hod_id'];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    // Head of Department — belongs to a User
    public function hod(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hod_id');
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
