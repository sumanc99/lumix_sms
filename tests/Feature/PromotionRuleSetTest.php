<?php

use App\Actions\Results\CreatePromotionRuleSetFromTemplate;
use App\Actions\Results\GradingSchemeTemplates;
use App\Actions\Results\PromotionRuleSetTemplates;
use App\Actions\Results\SavePromotionRuleSet;
use App\Actions\Results\ValidatePromotionRuleSet;
use App\Models\PromotionRule;
use App\Models\PromotionRuleSet;
use App\Models\School;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\Gate;

function ruleSetAdmin(): User
{
    return User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::Admin]);
}

/**
 * @return array<int, array<string, mixed>>
 */
function universityRules(): array
{
    return PromotionRuleSetTemplates::all()[GradingSchemeTemplates::UNIVERSITY_5_POINT]['rules'];
}

function ruleProblems(array $rules): string
{
    return implode(' ', app(ValidatePromotionRuleSet::class)->problems(['rules' => $rules]));
}

it('ships templates that pass validation', function (string $key) {
    expect(app(ValidatePromotionRuleSet::class)->problems(PromotionRuleSetTemplates::all()[$key]))->toBe([]);
})->with(array_keys(PromotionRuleSetTemplates::all()));

it('copies a template as an unconfirmed set with its rules in order and criteria stored the same way', function () {
    $admin = ruleSetAdmin();

    $set = app(CreatePromotionRuleSetFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::POLYTECHNIC_4_POINT, $admin);
    $rules = $set->rules()->with('criteria')->get();

    expect($set->isConfirmed())->toBeFalse()
        ->and($rules->pluck('outcome')->all())->toBe(['promote', 'withdraw', 'probation'])
        ->and($rules[0]->criteria->pluck('value', 'criterion')->all())->toBe(['min_cgpa' => '2.00'])
        ->and($rules[1]->only(['level_movement', 'sets_academic_status']))->toBe(['level_movement' => 'none', 'sets_academic_status' => 'withdrawn'])
        ->and($rules[1]->criteria->pluck('value', 'criterion')->all())->toBe(['previous_session_outcome' => 'probation'])
        ->and($rules[2]->criteria)->toHaveCount(0);
});

it('needs a last rule without conditions, and conditions on every other rule', function () {
    $rules = universityRules();

    expect(ruleProblems([]))->toContain('Add at least one rule.')
        ->and(ruleProblems([$rules[0]]))->toContain('The last rule (Rule 1) must have no conditions')
        ->and(ruleProblems([$rules[2], $rules[0], $rules[2]]))->toContain('Rule 1 has no conditions, so every student would stop there');
});

it('only lets a rule that takes the student off their level mark them withdrawn', function (array $change) {
    $rules = universityRules();
    $rules[1] = [...$rules[1], ...$change];

    expect(ruleProblems($rules))->toContain('must be marked withdrawn, and only a student who leaves can be');
})->with([
    'withdrawn but keeps a level' => [['level_movement' => 'stay']],
    'leaves but not withdrawn' => [['sets_academic_status' => null]],
]);

it('refuses criteria values that are not valid', function (string $criterion, mixed $value, string $problem) {
    $rules = universityRules();
    $rules[0] = ['outcome' => 'promote', 'level_movement' => 'next', $criterion => $value];

    expect(ruleProblems($rules))->toContain($problem);
})->with([
    'CGPA with 3 decimals' => ['min_cgpa', '1.005', 'must be a CGPA from 0 to 10'],
    'CGPA above 10' => ['min_cgpa', '11', 'must be a CGPA from 0 to 10'],
    'units not whole' => ['min_earned_units', '12.5', 'must be a whole number'],
    'percent above 100' => ['min_earned_ratio', '101', 'must be a percentage from 0 to 100'],
    'no course codes' => ['must_pass_courses', ' , ; ', 'must list at least one course code'],
    'unknown outcome' => ['previous_session_outcome', 'expelled', 'must be one of the outcomes'],
]);

it('stores criteria in one normal form', function () {
    $criteria = app(ValidatePromotionRuleSet::class)->criteria([
        'min_cgpa' => '1.5', 'min_earned_ratio' => '75', 'max_failed_courses' => '03',
        'must_pass_courses' => "gst101, GST  102;gst101\ncsc201",
        'max_outstanding_units' => '', 'min_earned_units' => null,
    ]);

    expect($criteria)->toBe([
        'min_cgpa' => '1.50', 'min_earned_ratio' => '75.00', 'max_failed_courses' => '3',
        'must_pass_courses' => 'GST101, GST 102, CSC201',
    ]);
});

it('keeps a confirmation while the rules stay the same, and clears it when their order changes', function () {
    $admin = ruleSetAdmin();
    $save = app(SavePromotionRuleSet::class);
    $set = app(CreatePromotionRuleSetFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::UNIVERSITY_5_POINT, $admin);

    $set = $save->handle($admin->school_id, $set, ['name' => $set->name, 'rules' => universityRules()], confirm: true, user: $admin);
    expect($set->isConfirmed())->toBeTrue();

    // read back from the database and saved again unchanged: still confirmed
    $set = $save->handle($admin->school_id, $set, $save->current($set), confirm: false, user: $admin);
    expect($set->isConfirmed())->toBeTrue();

    // withdraw tried before promote: a different rule set
    $rules = universityRules();
    $set = $save->handle($admin->school_id, $set, ['name' => $set->name, 'rules' => [$rules[1], $rules[0], $rules[2]]], confirm: false, user: $admin);

    expect($set->isConfirmed())->toBeFalse()
        ->and($set->rules()->pluck('outcome')->all())->toBe(['withdraw', 'promote', 'probation']);
});

it('saves nothing when the rules are invalid', function () {
    $admin = ruleSetAdmin();
    $set = app(CreatePromotionRuleSetFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::UNIVERSITY_5_POINT, $admin);

    expect(fn () => app(SavePromotionRuleSet::class)->handle($admin->school_id, $set, ['name' => $set->name, 'rules' => [universityRules()[0]]], confirm: true, user: $admin))
        ->toThrow(InvalidArgumentException::class)
        ->and($set->rules()->count())->toBe(3)
        ->and(PromotionRule::count())->toBe(3);
});

it('lets the Admin manage the school\'s rule sets and the Exam Officer only look at them', function () {
    $admin = ruleSetAdmin();
    $officer = User::factory()->create(['school_id' => $admin->school_id, 'role' => UserRole::ExamOfficer]);
    $set = PromotionRuleSet::factory()->create(['school_id' => $admin->school_id]);

    expect(Gate::forUser($admin)->allows('update', $set))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', PromotionRuleSet::factory()->create()))->toBeFalse()
        ->and(Gate::forUser($officer)->allows('view', $set))->toBeTrue()
        ->and(Gate::forUser($officer)->allows('update', $set))->toBeFalse();
});
