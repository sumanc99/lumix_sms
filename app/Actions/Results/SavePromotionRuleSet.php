<?php

namespace App\Actions\Results;

use App\Models\PromotionRule;
use App\Models\PromotionRuleCriterion;
use App\Models\PromotionRuleSet;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates or updates a promotion rule set with its rules, in the order
 * given, after checking them. Confirmation works as for grading schemes: kept
 * only while the rules stay the same. Once an active result policy uses the
 * set, only its name can change.
 */
class SavePromotionRuleSet
{
    public function __construct(private readonly ValidatePromotionRuleSet $validator) {}

    /**
     * @param  array<string, mixed>  $data  name and rules (each with outcome, level_movement, sets_academic_status and its criteria fields)
     *
     * @throws InvalidArgumentException listing every problem, when the rules are not valid
     */
    public function handle(int $schoolId, ?PromotionRuleSet $set, array $data, bool $confirm, User $user): PromotionRuleSet
    {
        $data['rules'] = array_values($data['rules'] ?? []);
        $problems = $this->validator->problems($data);

        if (blank($data['name'] ?? null)) {
            array_unshift($problems, 'The rule set needs a name.');
        }

        if ($problems !== []) {
            throw new InvalidArgumentException(implode(' ', $problems));
        }

        $name = trim((string) $data['name']);

        if (PromotionRuleSet::query()->where('school_id', $schoolId)->where('name', $name)->when($set !== null, fn ($query) => $query->whereKeyNot($set->id))->exists()) {
            throw new DomainException("This school already has a promotion rule set called \"{$name}\".");
        }

        return DB::transaction(function () use ($schoolId, $set, $data, $name, $confirm, $user): PromotionRuleSet {
            $before = $set !== null ? $this->fingerprint($this->current($set)['rules']) : null;
            $unchanged = $before !== null && $before === $this->fingerprint($data['rules']);

            if (! $unchanged && $set !== null && $set->isLocked()) {
                throw new DomainException(PromotionRuleSet::LOCKED_MESSAGE);
            }

            $set ??= new PromotionRuleSet(['school_id' => $schoolId, 'template_key' => $data['template_key'] ?? null]);
            $set->name = $name;

            if ($confirm) {
                if (! ($unchanged && $set->isConfirmed())) {
                    $set->fill(['confirmed_by' => $user->id, 'confirmed_at' => now()]);
                }
            } elseif (! $unchanged) {
                $set->fill(['confirmed_by' => null, 'confirmed_at' => null]);
            }

            $set->save();
            $set->rules()->delete();

            foreach ($data['rules'] as $index => $rule) {
                $saved = $set->rules()->create([
                    'school_id' => $set->school_id,
                    'position' => $index + 1,
                    'outcome' => (string) $rule['outcome'],
                    'level_movement' => (string) $rule['level_movement'],
                    'sets_academic_status' => filled($rule['sets_academic_status'] ?? null) ? (string) $rule['sets_academic_status'] : null,
                ]);

                foreach ($this->validator->criteria($rule) as $criterion => $value) {
                    $saved->criteria()->create(['school_id' => $set->school_id, 'criterion' => $criterion, 'value' => $value]);
                }
            }

            return $set->refresh();
        });
    }

    /**
     * The set's saved rules in the same shape as the form's data.
     *
     * @return array{name: string, rules: array<int, array<string, mixed>>}
     */
    public function current(PromotionRuleSet $set): array
    {
        return [
            'name' => $set->name,
            'rules' => $set->rules()->with('criteria')->get()->map(fn (PromotionRule $rule): array => [
                'outcome' => $rule->outcome,
                'level_movement' => $rule->level_movement,
                'sets_academic_status' => $rule->sets_academic_status,
                ...array_fill_keys(array_keys(PromotionRuleCriterion::CRITERIA), null),
                ...$rule->criteria->mapWithKeys(fn (PromotionRuleCriterion $criterion): array => [
                    $criterion->criterion => $criterion->value,
                ])->all(),
            ])->all(),
        ];
    }

    /**
     * The rules as confirmation vouches for them, in order (order matters:
     * the first match wins), with criteria in their stored form.
     *
     * @param  array<int, array<string, mixed>>  $rules
     */
    protected function fingerprint(array $rules): string
    {
        return json_encode(array_map(function (array $rule): array {
            $criteria = $this->validator->criteria($rule);
            ksort($criteria);

            return [(string) $rule['outcome'], (string) $rule['level_movement'], filled($rule['sets_academic_status'] ?? null) ? (string) $rule['sets_academic_status'] : null, $criteria];
        }, array_values($rules)), JSON_THROW_ON_ERROR);
    }
}
