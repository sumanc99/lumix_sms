<?php

use App\Actions\Results\UpdateSchoolResultSettings;
use App\Models\PromotionRuleCriterion;
use App\Models\School;
use App\Models\SchoolResultSetting;
use App\Models\SchoolResultSettingChange;
use App\Models\User;
use App\Models\UserRole;

function settingsStaff(): array
{
    $school = School::factory()->create();

    return [
        'admin' => User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin, 'name' => 'Grace Admin']),
        'officer' => User::factory()->create(['school_id' => $school->id, 'role' => UserRole::ExamOfficer]),
    ];
}

it('lets the Admin and the Exam Officer finalize and reopen until the school says otherwise', function () {
    ['admin' => $admin, 'officer' => $officer] = settingsStaff();
    $settings = SchoolResultSetting::forSchool($admin->school_id);
    $otherAdmin = User::factory()->create(['role' => UserRole::Admin]);

    expect($settings->exists)->toBeFalse()
        ->and($settings->canFinalize($admin))->toBeTrue()
        ->and($settings->canFinalize($officer))->toBeTrue()
        ->and($settings->canReopen($officer))->toBeTrue()
        ->and($settings->warn_same_person)->toBeTrue()
        ->and($settings->allow_self_approved_fail_to_pass)->toBeFalse()
        ->and($settings->canFinalize($otherAdmin))->toBeFalse();
});

it('saves the settings and records each one that changed, with who changed it', function () {
    ['admin' => $admin, 'officer' => $officer] = settingsStaff();
    $update = fn (array $changes) => app(UpdateSchoolResultSettings::class)->handle($admin->school_id, [...SchoolResultSetting::DEFAULTS, ...$changes], $admin);

    $update(['reopen_roles' => [UserRole::Admin->value], 'allow_self_approved_fail_to_pass' => true]);
    $settings = SchoolResultSetting::forSchool($admin->school_id);

    expect($settings->canReopen($officer))->toBeFalse()
        ->and($settings->canReopen($admin))->toBeTrue()
        ->and($settings->canFinalize($officer))->toBeTrue()
        ->and(SchoolResultSettingChange::query()->orderBy('setting')->get()->map->only(['setting', 'old_value', 'new_value', 'changed_by'])->all())->toBe([
            ['setting' => 'allow_self_approved_fail_to_pass', 'old_value' => false, 'new_value' => true, 'changed_by' => 'Grace Admin'],
            ['setting' => 'reopen_roles', 'old_value' => ['Admin', 'Exam Officer'], 'new_value' => ['Admin'], 'changed_by' => 'Grace Admin'],
        ]);

    // the same choices again, roles in another order: nothing recorded
    $update(['reopen_roles' => [UserRole::Admin->value], 'finalize_roles' => [UserRole::ExamOfficer->value, UserRole::Admin->value], 'allow_self_approved_fail_to_pass' => true]);

    expect(SchoolResultSettingChange::count())->toBe(2);
});

it('never leaves the Admin unable to finalize or reopen', function (array $roles, string $problem) {
    ['admin' => $admin] = settingsStaff();

    expect(fn () => app(UpdateSchoolResultSettings::class)->handle($admin->school_id, [...SchoolResultSetting::DEFAULTS, 'finalize_roles' => $roles], $admin))
        ->toThrow(InvalidArgumentException::class, $problem)
        ->and(SchoolResultSetting::count())->toBe(0);
})->with([
    'Exam Officer only' => [[UserRole::ExamOfficer->value], 'The Admin must always be able to finalize results.'],
    'nobody' => [[], 'The Admin must always be able to finalize results.'],
    'another role' => [[UserRole::Admin->value, UserRole::SuperAdmin->value], 'Only the Admin and the Exam Officer'],
]);

it('describes a promotion condition in words', function () {
    expect((new PromotionRuleCriterion(['criterion' => 'min_cgpa', 'value' => '1.00']))->describe())->toBe('CGPA at least 1.00')
        ->and((new PromotionRuleCriterion(['criterion' => 'previous_session_outcome', 'value' => 'probation']))->describe())->toBe('Last year\'s outcome was Probation')
        ->and((new PromotionRuleCriterion(['criterion' => 'min_earned_ratio', 'value' => '75.00']))->describe())->toBe('% of units taken that were passed, at least 75.00%');
});
