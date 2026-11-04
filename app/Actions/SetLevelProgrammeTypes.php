<?php

namespace App\Actions;

use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Level;
use App\Models\LevelProgrammeTypeChange;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Sets the programme type (degree | diploma) of a school's levels from an
 * explicit mapping - never guessed. Only the levels named are touched, a
 * value already set is kept unless forced, and every change is written to
 * level_programme_type_changes and the log.
 */
class SetLevelProgrammeTypes
{
    public const SET = 'set';

    public const UNCHANGED = 'unchanged';

    public const SKIPPED = 'skipped';

    public const OVERWRITE = 'overwrite';

    public const NOT_MAPPED = 'not mapped';

    /**
     * What applying the mapping would do to each of the school's levels,
     * without changing anything.
     *
     * @param  array<string, string>  $mapping  level code => programme type
     * @return array<int, array{level: Level, current: ?string, new: ?string, action: string, students: int, courses: int, registrations: int}>
     *
     * @throws InvalidArgumentException when the mapping names an unknown programme type or level, or would retype a level on a progression path
     */
    public function plan(School $school, array $mapping, bool $force = false): array
    {
        $levels = Level::query()->where('school_id', $school->id)->orderBy('sort_order')->get();

        $this->validate($levels->pluck('code')->all(), $mapping);

        $rows = $levels->map(fn (Level $level): array => [
            'level' => $level,
            'current' => $level->programme_type,
            'new' => $mapping[$level->code] ?? null,
            'action' => $this->actionFor($level->programme_type, $mapping[$level->code] ?? null, array_key_exists($level->code, $mapping), $force),
            ...$this->usage($school, $level->code),
        ])->values()->all();

        // a path only holds levels of its own type, so even --force can't retype one on a path
        $onPaths = array_map(
            fn (array $row): string => $row['level']->code,
            array_filter($rows, fn (array $row): bool => $row['action'] === self::OVERWRITE && $row['level']->isOnProgressionPath()),
        );

        if ($onPaths !== []) {
            throw new InvalidArgumentException('These levels are on a progression path, so their programme type can\'t be changed even with --force: '.implode(', ', $onPaths).'. Remove them from the path first. Nothing was changed.');
        }

        return $rows;
    }

    /**
     * Applies the mapping in one transaction and returns the same rows as
     * plan(), as they stood just before the change.
     *
     * @param  array<string, string>  $mapping  level code => programme type
     * @return array<int, array{level: Level, current: ?string, new: ?string, action: string, students: int, courses: int, registrations: int}>
     *
     * @throws InvalidArgumentException when the mapping names an unknown programme type or level
     */
    public function apply(School $school, array $mapping, string $changedBy, bool $force = false): array
    {
        if (blank($changedBy)) {
            throw new InvalidArgumentException('Say who is making this change.');
        }

        return DB::transaction(function () use ($school, $mapping, $changedBy, $force): array {
            Level::query()->where('school_id', $school->id)->lockForUpdate()->get();

            $rows = $this->plan($school, $mapping, $force);
            $now = now();

            foreach ($rows as $row) {
                if (! in_array($row['action'], [self::SET, self::OVERWRITE], true)) {
                    continue;
                }

                $level = $row['level'];
                $level->programme_type = $row['new'];
                $level->save();

                LevelProgrammeTypeChange::create([
                    'school_id' => $school->id,
                    'level_id' => $level->id,
                    'level_code' => $level->code,
                    'old_programme_type' => $row['current'],
                    'new_programme_type' => $row['new'],
                    'source' => LevelProgrammeTypeChange::SOURCE_CONSOLE,
                    'changed_by' => $changedBy,
                    'changed_at' => $now,
                ]);

                Log::info('Level programme type changed', [
                    'school_id' => $school->id,
                    'level_id' => $level->id,
                    'level_code' => $level->code,
                    'old' => $row['current'],
                    'new' => $row['new'],
                    'changed_by' => $changedBy,
                    'source' => LevelProgrammeTypeChange::SOURCE_CONSOLE,
                ]);
            }

            return $rows;
        });
    }

    /**
     * @param  array<int, mixed>  $codes  the school's level codes
     * @param  array<string, string>  $mapping
     */
    protected function validate(array $codes, array $mapping): void
    {
        $badTypes = array_diff(array_unique(array_values($mapping)), array_keys(Department::PROGRAMME_TYPES));

        if ($badTypes !== []) {
            throw new InvalidArgumentException('Unknown programme type: '.implode(', ', $badTypes).'. Use one of: '.implode(', ', array_keys(Department::PROGRAMME_TYPES)).'.');
        }

        $unknown = array_diff(array_keys($mapping), $codes);

        if ($unknown !== []) {
            throw new InvalidArgumentException('This school has no level with code: '.implode(', ', $unknown).'. Nothing was changed.');
        }
    }

    protected function actionFor(?string $current, ?string $new, bool $mapped, bool $force): string
    {
        return match (true) {
            ! $mapped => self::NOT_MAPPED,
            $current === $new => self::UNCHANGED,
            $current === null => self::SET,
            $force => self::OVERWRITE,
            default => self::SKIPPED,
        };
    }

    /**
     * How much of the school uses a level, so an operator sees what a change
     * would touch before making it.
     *
     * @return array{students: int, courses: int, registrations: int}
     */
    protected function usage(School $school, string $code): array
    {
        return [
            'students' => Student::query()->where('school_id', $school->id)->where('level', $code)->count(),
            'courses' => Course::query()->where('school_id', $school->id)->where('level_code', $code)->count(),
            'registrations' => CourseRegistration::query()
                ->whereIn('student_id', Student::query()->select('id')->where('school_id', $school->id))
                ->where(fn (Builder $query) => $query->where('student_level_code', $code)->orWhere('course_level_code', $code))
                ->count(),
        ];
    }
}
