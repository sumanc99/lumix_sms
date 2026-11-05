<?php

use App\Actions\Results\ActivateResultPolicyVersion;
use App\Actions\Results\CreateResultPolicyFromTemplate;
use App\Actions\Results\DuplicateResultPolicyVersion;
use App\Actions\Results\GradingSchemeTemplates;
use App\Actions\Results\ResolveResultPolicy;
use App\Actions\Results\SaveGradingScheme;
use App\Actions\Results\SavePromotionRuleSet;
use App\Actions\Results\SaveResultPolicyVersion;
use App\Models\GradingScheme;
use App\Models\PromotionRuleSet;
use App\Models\ResultPolicy;
use App\Models\ResultPolicyVersion;
use App\Models\School;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\Gate;

function policyAdmin(): User
{
    return User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::Admin]);
}

/**
 * A draft version from the template for this scope, with its grading scheme
 * and promotion rules confirmed so it can be activated.
 */
function confirmedDraft(User $admin, string $scope = ResultPolicy::DEFAULT_SCOPE, string $template = GradingSchemeTemplates::UNIVERSITY_5_POINT): ResultPolicyVersion
{
    $version = app(CreateResultPolicyFromTemplate::class)->handle($admin->school_id, $template, $scope, $admin);

    $schemes = app(SaveGradingScheme::class);
    $schemes->handle($admin->school_id, $version->gradingScheme, $schemes->current($version->gradingScheme), confirm: true, user: $admin);
    $ruleSets = app(SavePromotionRuleSet::class);
    $ruleSets->handle($admin->school_id, $version->promotionRuleSet, $ruleSets->current($version->promotionRuleSet), confirm: true, user: $admin);

    return $version->refresh();
}

function activate(ResultPolicyVersion $version, string $year, User $admin): ResultPolicyVersion
{
    return app(ActivateResultPolicyVersion::class)->handle($version, $year, $admin);
}

it('creates a whole policy from a template as a draft, reusing the school\'s copies of the scheme and rules', function () {
    $admin = policyAdmin();

    $default = app(CreateResultPolicyFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::UNIVERSITY_5_POINT, ResultPolicy::DEFAULT_SCOPE, $admin);
    $degree = app(CreateResultPolicyFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::UNIVERSITY_5_POINT, 'degree', $admin);

    expect($default->only(['status', 'version_number', 'repeat_policy', 'missing_score_policy', 'failed_electives_outstanding']))
        ->toBe(['status' => 'draft', 'version_number' => 1, 'repeat_policy' => 'latest', 'missing_score_policy' => 'incomplete', 'failed_electives_outstanding' => true])
        ->and($default->policy->scope_key)->toBe(ResultPolicy::DEFAULT_SCOPE)
        ->and($degree->policy->programme_type)->toBe('degree')
        ->and($degree->grading_scheme_id)->toBe($default->grading_scheme_id)
        ->and(GradingScheme::count())->toBe(1)
        ->and(PromotionRuleSet::count())->toBe(1);
});

it('activates only with a confirmed scheme and rules and a proper academic year', function () {
    $admin = policyAdmin();
    $unconfirmed = app(CreateResultPolicyFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::UNIVERSITY_5_POINT, ResultPolicy::DEFAULT_SCOPE, $admin);

    expect(fn () => activate($unconfirmed, '2026/2027', $admin))->toThrow(DomainException::class, 'hasn\'t been confirmed yet');

    $version = confirmedDraft($admin, 'degree');

    expect(fn () => activate($version, '2026-2027', $admin))->toThrow(DomainException::class, 'two consecutive years');

    activate($version, '2026/2027', $admin);

    expect($version->fresh()->only(['status', 'effective_from_academic_year', 'effective_from_year', 'activated_by']))
        ->toBe(['status' => 'active', 'effective_from_academic_year' => '2026/2027', 'effective_from_year' => 2026, 'activated_by' => $admin->id])
        ->and(fn () => activate($version->fresh(), '2027/2028', $admin))->toThrow(DomainException::class, 'Only a draft version can be activated.');
});

it('finds the version in force for a year: from its year until a later version\'s', function () {
    $admin = policyAdmin();
    $first = activate(confirmedDraft($admin), '2025/2026', $admin);
    $second = activate(app(DuplicateResultPolicyVersion::class)->handle($first, $admin), '2027/2028', $admin);
    $resolve = fn (string $year) => app(ResolveResultPolicy::class)->version($admin->school_id, 'degree', $year)?->id;

    expect($resolve('2024/2025'))->toBeNull()
        ->and($resolve('2025/2026'))->toBe($first->id)
        ->and($resolve('2026/2027'))->toBe($first->id)
        ->and($resolve('2027/2028'))->toBe($second->id)
        ->and($resolve('2030/2031'))->toBe($second->id);
});

it('uses a programme\'s own policy once it is in force, and the school default otherwise', function () {
    $admin = policyAdmin();
    $default = activate(confirmedDraft($admin), '2025/2026', $admin);
    $degree = activate(confirmedDraft($admin, 'degree'), '2026/2027', $admin);
    $resolve = fn (?string $programme, string $year) => app(ResolveResultPolicy::class)->version($admin->school_id, $programme, $year)?->id;

    expect($resolve('degree', '2026/2027'))->toBe($degree->id)
        ->and($resolve('degree', '2025/2026'))->toBe($default->id)
        ->and($resolve('diploma', '2026/2027'))->toBe($default->id)
        ->and($resolve(null, '2026/2027'))->toBe($default->id)
        ->and(app(ResolveResultPolicy::class)->version(School::factory()->create()->id, 'degree', '2026/2027'))->toBeNull();
});

it('retires the version a newer one replaces for the same year', function () {
    $admin = policyAdmin();
    $first = activate(confirmedDraft($admin), '2026/2027', $admin);
    $second = activate(app(DuplicateResultPolicyVersion::class)->handle($first, $admin), '2026/2027', $admin);

    expect($first->fresh()->status)->toBe(ResultPolicyVersion::RETIRED)
        ->and($first->fresh()->retired_at)->not->toBeNull()
        ->and($second->version_number)->toBe(2)
        ->and(app(ResolveResultPolicy::class)->version($admin->school_id, null, '2026/2027')->id)->toBe($second->id);
});

it('edits drafts only; a version in force is changed through a duplicate', function () {
    $admin = policyAdmin();
    $version = activate(confirmedDraft($admin), '2026/2027', $admin);
    $settings = $version->only(['grading_scheme_id', 'promotion_rule_set_id', 'repeat_policy', 'missing_score_policy', 'max_moderation_delta', 'failed_electives_outstanding']);

    expect(fn () => app(SaveResultPolicyVersion::class)->handle($version->policy, $version, [...$settings, 'repeat_policy' => 'highest'], $admin))
        ->toThrow(DomainException::class, SaveResultPolicyVersion::NOT_DRAFT_MESSAGE);

    $copy = app(DuplicateResultPolicyVersion::class)->handle($version, $admin);
    $copy = app(SaveResultPolicyVersion::class)->handle($copy->policy, $copy, [...$settings, 'repeat_policy' => 'highest'], $admin);

    expect($copy->only(['status', 'version_number', 'repeat_policy']))->toBe(['status' => 'draft', 'version_number' => 2, 'repeat_policy' => 'highest'])
        ->and($version->fresh()->repeat_policy)->toBe('latest');
});

it('refuses a scheme or rules of another school, and settings that are not valid', function () {
    $admin = policyAdmin();
    $version = confirmedDraft($admin);
    $other = confirmedDraft(policyAdmin());

    expect(fn () => app(SaveResultPolicyVersion::class)->handle($version->policy, $version, [
        'grading_scheme_id' => $other->grading_scheme_id, 'promotion_rule_set_id' => $other->promotion_rule_set_id,
        'repeat_policy' => 'sometimes', 'missing_score_policy' => 'fail', 'max_moderation_delta' => '101',
    ], $admin))->toThrow(InvalidArgumentException::class, 'Choose one of this school\'s grading schemes. Choose one of this school\'s promotion rule sets. Choose which attempt counts when a course is repeated. The largest moderation must be a mark from 0 to 100');
});

it('locks the values of a scheme and rules once a version using them is in force, but not their names', function () {
    $admin = policyAdmin();
    $version = confirmedDraft($admin);
    $scheme = $version->gradingScheme;
    $schemes = app(SaveGradingScheme::class);
    $values = $schemes->current($scheme);
    $values['bands'][0]['remark'] = 'Failed';

    // a draft does not lock anything
    $scheme = $schemes->handle($admin->school_id, $scheme, $values, confirm: true, user: $admin);
    activate($version, '2026/2027', $admin);
    $values['bands'][0]['remark'] = 'Fail';

    expect(fn () => $schemes->handle($admin->school_id, $scheme, $values, confirm: true, user: $admin))->toThrow(DomainException::class, GradingScheme::LOCKED_MESSAGE)
        ->and($schemes->handle($admin->school_id, $scheme, [...$schemes->current($scheme), 'name' => 'Renamed'], confirm: false, user: $admin)->name)->toBe('Renamed');

    $ruleSets = app(SavePromotionRuleSet::class);
    $rules = $ruleSets->current($version->promotionRuleSet);
    $rules['rules'][0]['min_cgpa'] = '1.50';

    expect(fn () => $ruleSets->handle($admin->school_id, $version->promotionRuleSet, $rules, confirm: true, user: $admin))
        ->toThrow(DomainException::class, PromotionRuleSet::LOCKED_MESSAGE);
});

it('keeps what a version uses, and a policy that has been in force', function () {
    $admin = policyAdmin();
    $draft = confirmedDraft($admin);

    expect(Gate::forUser($admin)->inspect('delete', $draft->gradingScheme)->message())->toContain('uses this grading scheme')
        ->and(Gate::forUser($admin)->inspect('delete', $draft->promotionRuleSet)->message())->toContain('uses these promotion rules')
        ->and(Gate::forUser($admin)->allows('delete', $draft->policy))->toBeTrue();

    activate($draft, '2026/2027', $admin);

    expect(Gate::forUser($admin)->inspect('delete', $draft->policy->fresh())->message())->toContain('has been in force');
});

it('freezes the version for the engine, the same every time', function () {
    $admin = policyAdmin();
    $version = activate(confirmedDraft($admin, 'diploma', GradingSchemeTemplates::POLYTECHNIC_4_POINT), '2026/2027', $admin);
    $resolve = app(ResolveResultPolicy::class);

    $snapshot = $resolve->snapshot($admin->school_id, 'diploma', '2027/2028');

    expect($snapshot->versionId)->toBe($version->id)
        ->and($snapshot->scale->maxGradePoint)->toBe(400)
        ->and($snapshot->classes)->toHaveCount(4)
        ->and(array_map(fn ($rule) => $rule->outcome, $snapshot->promotionRules))->toBe(['promote', 'withdraw', 'probation'])
        ->and($snapshot->promotionRules[0]->criteria)->toBe(['min_cgpa' => '2.00'])
        ->and($snapshot->hash())->toBe($resolve->snapshot($admin->school_id, 'diploma', '2026/2027')->hash())
        ->and($resolve->snapshot($admin->school_id, 'diploma', '2025/2026'))->toBeNull();
});
