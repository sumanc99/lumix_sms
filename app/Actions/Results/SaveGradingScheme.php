<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\Scaled;
use App\Models\GradingScheme;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates or updates a grading scheme with its bands, after checking them.
 * Confirmation ("the school has checked every value") is kept only while the
 * values stay the same: ticking it stamps who and when; saving changed values
 * without ticking it clears it, so a changed scheme is never silently
 * treated as checked. Once an active result policy uses the scheme, only its
 * name can change.
 */
class SaveGradingScheme
{
    public function __construct(private readonly ValidateGradingScheme $validator) {}

    /**
     * @param  array<string, mixed>  $data  name, the scheme's values, bands and classification_bands
     *
     * @throws InvalidArgumentException listing every problem, when the values are not valid
     */
    public function handle(int $schoolId, ?GradingScheme $scheme, array $data, bool $confirm, User $user): GradingScheme
    {
        $data['bands'] = array_values($data['bands'] ?? []);
        $data['classification_bands'] = array_values($data['classification_bands'] ?? []);

        $problems = $this->validator->problems($data);

        if (blank($data['name'] ?? null)) {
            array_unshift($problems, 'The scheme needs a name.');
        }

        if ($problems !== []) {
            throw new InvalidArgumentException(implode(' ', $problems));
        }

        $nameTaken = GradingScheme::query()
            ->where('school_id', $schoolId)
            ->where('name', trim((string) $data['name']))
            ->when($scheme !== null, fn ($query) => $query->whereKeyNot($scheme->id))
            ->exists();

        if ($nameTaken) {
            throw new DomainException('This school already has a grading scheme called "'.trim((string) $data['name']).'".');
        }

        return DB::transaction(function () use ($schoolId, $scheme, $data, $confirm, $user): GradingScheme {
            $before = $scheme !== null ? $this->fingerprint($this->current($scheme)) : null;
            $scheme ??= new GradingScheme(['school_id' => $schoolId, 'template_key' => $data['template_key'] ?? null]);

            $scheme->fill([
                'name' => trim((string) $data['name']),
                'course_total_score' => (string) $data['course_total_score'],
                'score_precision' => (int) $data['score_precision'],
                'score_rounding' => (string) $data['score_rounding'],
                'max_grade_point' => (string) $data['max_grade_point'],
                'result_decimals' => (int) $data['result_decimals'],
                'result_rounding' => (string) $data['result_rounding'],
            ]);

            $unchanged = $before !== null && $before === $this->fingerprint($data);

            if (! $unchanged && $scheme->exists && $scheme->isLocked()) {
                throw new DomainException(GradingScheme::LOCKED_MESSAGE);
            }

            if ($confirm) {
                if (! ($unchanged && $scheme->isConfirmed())) {
                    $scheme->fill(['confirmed_by' => $user->id, 'confirmed_at' => now()]);
                }
            } elseif (! $unchanged) {
                $scheme->fill(['confirmed_by' => null, 'confirmed_at' => null]);
            }

            $scheme->save();
            $this->replaceBands($scheme, $data);

            return $scheme->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function replaceBands(GradingScheme $scheme, array $data): void
    {
        $scheme->bands()->delete();
        $scheme->classificationBands()->delete();

        $bands = $data['bands'];
        usort($bands, fn (array $a, array $b): int => Scaled::parse((string) $a['min_score'], Scaled::SCORE) <=> Scaled::parse((string) $b['min_score'], Scaled::SCORE));

        foreach ($bands as $position => $band) {
            $scheme->bands()->create([
                'school_id' => $scheme->school_id,
                'position' => $position + 1,
                'label' => trim((string) $band['label']),
                'min_score' => (string) $band['min_score'],
                'max_score' => (string) $band['max_score'],
                'grade_point' => (string) $band['grade_point'],
                'is_pass' => (bool) ($band['is_pass'] ?? false),
                'remark' => filled($band['remark'] ?? null) ? trim((string) $band['remark']) : null,
            ]);
        }

        $classes = $data['classification_bands'];
        usort($classes, fn (array $a, array $b): int => [$a['kind'], Scaled::parse((string) $a['min_cgpa'], Scaled::POINT)] <=> [$b['kind'], Scaled::parse((string) $b['min_cgpa'], Scaled::POINT)]);

        foreach ($classes as $position => $class) {
            $scheme->classificationBands()->create([
                'school_id' => $scheme->school_id,
                'kind' => (string) $class['kind'],
                'position' => $position + 1,
                'label' => trim((string) $class['label']),
                'min_cgpa' => (string) $class['min_cgpa'],
                'max_cgpa' => (string) $class['max_cgpa'],
            ]);
        }
    }

    /**
     * The scheme's saved values in the same shape as the form's data.
     *
     * @return array<string, mixed>
     */
    public function current(GradingScheme $scheme): array
    {
        return [
            ...$scheme->only(['name', 'course_total_score', 'score_precision', 'score_rounding', 'max_grade_point', 'result_decimals', 'result_rounding']),
            'bands' => $scheme->bands()->get()->map->only(['label', 'min_score', 'max_score', 'grade_point', 'is_pass', 'remark'])->all(),
            'classification_bands' => $scheme->classificationBands()->get()->map->only(['kind', 'label', 'min_cgpa', 'max_cgpa'])->all(),
        ];
    }

    /**
     * The values that confirmation vouches for, compared exactly (as scaled
     * integers, in a fixed order), so "70" and "70.00" count as the same and
     * a reordered list is not a change. The name is not one of them.
     *
     * @param  array<string, mixed>  $data
     */
    protected function fingerprint(array $data): string
    {
        $bands = array_map(fn (array $band): array => [
            mb_strtolower(trim((string) $band['label'])),
            Scaled::parse((string) $band['min_score'], Scaled::SCORE),
            Scaled::parse((string) $band['max_score'], Scaled::SCORE),
            Scaled::parse((string) $band['grade_point'], Scaled::POINT),
            (bool) ($band['is_pass'] ?? false),
            trim((string) ($band['remark'] ?? '')),
        ], array_values($data['bands']));
        sort($bands);

        $classes = array_map(fn (array $class): array => [
            (string) $class['kind'],
            mb_strtolower(trim((string) $class['label'])),
            Scaled::parse((string) $class['min_cgpa'], Scaled::POINT),
            Scaled::parse((string) $class['max_cgpa'], Scaled::POINT),
        ], array_values($data['classification_bands']));
        sort($classes);

        return json_encode([
            Scaled::parse((string) $data['course_total_score'], Scaled::SCORE),
            (int) $data['score_precision'],
            (string) $data['score_rounding'],
            Scaled::parse((string) $data['max_grade_point'], Scaled::POINT),
            (int) $data['result_decimals'],
            (string) $data['result_rounding'],
            $bands,
            $classes,
        ], JSON_THROW_ON_ERROR);
    }
}
