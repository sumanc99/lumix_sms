<?php

namespace App\Models;

use Database\Factories\ProgressionPathFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The ordered levels a department's students move through. Built by hand:
 * levels are only ever set through setLevels(), which checks them.
 */
class ProgressionPath extends Model
{
    /** @use HasFactory<ProgressionPathFactory> */
    use HasFactory;

    public const IN_USE_MESSAGE = 'Departments still follow this path, so it can\'t be deleted. Give those departments another path first.';

    protected $fillable = ['school_id', 'name', 'programme_type'];

    protected $casts = [
        'semesters_per_year' => 'integer',
    ];

    public const PROGRAMME_TYPE_LOCKED_MESSAGE = 'This path already has levels or departments, so its programme type can\'t be changed. Create a new path instead.';

    protected static function booted(): void
    {
        static::updating(function (ProgressionPath $path): void {
            if ($path->isDirty('programme_type') && ($path->levels()->exists() || $path->departments()->exists())) {
                throw new DomainException(self::PROGRAMME_TYPE_LOCKED_MESSAGE);
            }
        });
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * In path order, first level first.
     */
    public function levels(): HasMany
    {
        return $this->hasMany(ProgressionPathLevel::class)->orderBy('position');
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    /**
     * @return array<int, string> level codes in path order
     */
    public function levelCodes(): array
    {
        return $this->levels()->pluck('level_code')->all();
    }

    public function firstLevelCode(): ?string
    {
        return $this->levels()->value('level_code');
    }

    /**
     * "100L → 200L → 300L (final)", for lists.
     */
    public function summary(): string
    {
        $codes = $this->levelCodes();

        return $codes === [] ? 'No levels yet' : implode(' → ', $codes).' (final)';
    }

    /**
     * What is wrong with a list of level codes for a path of this school and
     * programme type, in path order: empty, repeated, unknown to the school,
     * or not of the path's programme type (a level with no type is refused
     * too). Empty when the list is fine. Positions and the single final level
     * come from the order itself, so they are always continuous and unique.
     *
     * @param  array<int, mixed>  $levelCodes
     * @return array<int, string>
     */
    public static function levelProblems(int $schoolId, ?string $programmeType, array $levelCodes): array
    {
        if ($levelCodes === []) {
            return ['Add at least one level.'];
        }

        $problems = [];
        $repeated = array_keys(array_filter(array_count_values(array_map('strval', $levelCodes)), fn (int $count): bool => $count > 1));

        if ($repeated !== []) {
            $problems[] = 'Each level can appear only once: '.implode(', ', $repeated).'.';
        }

        $types = Level::query()->where('school_id', $schoolId)->whereIn('code', $levelCodes)->pluck('programme_type', 'code');
        $unknown = array_diff(array_unique($levelCodes), $types->keys()->all());

        if ($unknown !== []) {
            $problems[] = 'This school has no level with code: '.implode(', ', $unknown).'.';
        }

        $label = Level::PROGRAMME_TYPES[$programmeType] ?? 'this programme';
        $wrongType = $types->filter(fn (?string $type): bool => $type !== $programmeType)->keys()->all();

        if ($wrongType !== []) {
            $problems[] = "Only {$label} levels can be on a {$label} path: ".implode(', ', $wrongType).'.';
        }

        return $problems;
    }

    /**
     * Replaces the path's levels with these codes, in this order: positions
     * 1, 2, 3 ... and the last one final.
     *
     * @param  array<int, string>  $levelCodes
     *
     * @throws InvalidArgumentException listing every problem, when the list is not valid
     */
    public function setLevels(array $levelCodes): void
    {
        $levelCodes = array_values($levelCodes);
        $problems = static::levelProblems($this->school_id, $this->programme_type, $levelCodes);

        if ($problems !== []) {
            throw new InvalidArgumentException(implode(' ', $problems));
        }

        DB::transaction(function () use ($levelCodes): void {
            $this->levels()->delete();

            foreach ($levelCodes as $index => $code) {
                $this->levels()->create([
                    'school_id' => $this->school_id,
                    'level_code' => $code,
                    'position' => $index + 1,
                    'is_final' => $index === count($levelCodes) - 1,
                ]);
            }
        });
    }
}
