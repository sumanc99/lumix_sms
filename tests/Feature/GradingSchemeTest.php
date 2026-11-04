<?php

use App\Actions\Results\CreateGradingSchemeFromTemplate;
use App\Actions\Results\Engine\GradeCalculator;
use App\Actions\Results\GradingSchemeTemplates;
use App\Actions\Results\SaveGradingScheme;
use App\Actions\Results\ValidateGradingScheme;
use App\Models\GradingScheme;
use App\Models\School;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\Gate;

function schemeAdmin(?School $school = null): User
{
    return User::factory()->create(['school_id' => ($school ?? School::factory()->create())->id, 'role' => UserRole::Admin]);
}

/**
 * The 5-point template's values with some bands replaced.
 *
 * @return array<string, mixed>
 */
function universityScheme(array $changes = []): array
{
    return array_replace(GradingSchemeTemplates::all()[GradingSchemeTemplates::UNIVERSITY_5_POINT], $changes);
}

it('ships templates that pass validation', function (string $key) {
    expect(app(ValidateGradingScheme::class)->problems(GradingSchemeTemplates::all()[$key]))->toBe([]);
})->with(array_keys(GradingSchemeTemplates::all()));

it('copies a template into the school as an unconfirmed scheme the engine can grade with', function () {
    $admin = schemeAdmin();

    $scheme = app(CreateGradingSchemeFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::POLYTECHNIC_4_POINT, $admin);
    $grade = fn (string $score) => (new GradeCalculator($scheme->toScale()))->grade($score)->band;

    expect($scheme->isConfirmed())->toBeFalse()
        ->and($scheme->template_key)->toBe(GradingSchemeTemplates::POLYTECHNIC_4_POINT)
        ->and($scheme->bands)->toHaveCount(9)
        ->and($scheme->classificationBands)->toHaveCount(4)
        ->and($grade('39.4')->label)->toBe('F')
        ->and($grade('39.5')->label)->toBe('E')
        ->and($grade('74.5')->label)->toBe('A')
        ->and($grade('72')->gradePoint)->toBe(350);
});

it('refuses bands with a gap, an overlap, or that do not reach both ends', function (array $bands, string $problem) {
    expect(implode(' ', app(ValidateGradingScheme::class)->problems(universityScheme(['bands' => $bands]))))->toContain($problem);
})->with([
    'gap' => [[['label' => 'F', 'min_score' => '0', 'max_score' => '39', 'grade_point' => '0', 'is_pass' => false], ['label' => 'A', 'min_score' => '41', 'max_score' => '100', 'grade_point' => '5', 'is_pass' => true]], 'No band covers the scores between 39 and 41'],
    'overlap' => [[['label' => 'F', 'min_score' => '0', 'max_score' => '40', 'grade_point' => '0', 'is_pass' => false], ['label' => 'A', 'min_score' => '40', 'max_score' => '100', 'grade_point' => '5', 'is_pass' => true]], '"F" and "A" overlap'],
    'not from 0' => [[['label' => 'F', 'min_score' => '1', 'max_score' => '39', 'grade_point' => '0', 'is_pass' => false], ['label' => 'A', 'min_score' => '40', 'max_score' => '100', 'grade_point' => '5', 'is_pass' => true]], 'must start at 0'],
    'not to the total' => [[['label' => 'F', 'min_score' => '0', 'max_score' => '39', 'grade_point' => '0', 'is_pass' => false], ['label' => 'A', 'min_score' => '40', 'max_score' => '99', 'grade_point' => '5', 'is_pass' => true]], 'must end at the course total of 100'],
]);

it('refuses bands without a pass or a fail, falling grade points, repeated labels, or points above the maximum', function (array $bands, string $problem) {
    expect(implode(' ', app(ValidateGradingScheme::class)->problems(universityScheme(['bands' => $bands]))))->toContain($problem);
})->with([
    'no fail' => [[['label' => 'E', 'min_score' => '0', 'max_score' => '39', 'grade_point' => '1', 'is_pass' => true], ['label' => 'A', 'min_score' => '40', 'max_score' => '100', 'grade_point' => '5', 'is_pass' => true]], 'At least one band must be a fail'],
    'no pass' => [[['label' => 'F', 'min_score' => '0', 'max_score' => '39', 'grade_point' => '0', 'is_pass' => false], ['label' => 'F2', 'min_score' => '40', 'max_score' => '100', 'grade_point' => '0', 'is_pass' => false]], 'At least one band must be a pass'],
    'pass below a fail' => [[['label' => 'E', 'min_score' => '0', 'max_score' => '39', 'grade_point' => '1', 'is_pass' => true], ['label' => 'F', 'min_score' => '40', 'max_score' => '100', 'grade_point' => '1', 'is_pass' => false]], '"F" is a fail but "E", for lower scores, is a pass'],
    'falling points' => [[['label' => 'F', 'min_score' => '0', 'max_score' => '39', 'grade_point' => '0', 'is_pass' => false], ['label' => 'B', 'min_score' => '40', 'max_score' => '69', 'grade_point' => '4', 'is_pass' => true], ['label' => 'A', 'min_score' => '70', 'max_score' => '100', 'grade_point' => '3', 'is_pass' => true]], '"A" has a lower grade point than "B"'],
    'repeated label' => [[['label' => 'F', 'min_score' => '0', 'max_score' => '39', 'grade_point' => '0', 'is_pass' => false], ['label' => 'f', 'min_score' => '40', 'max_score' => '100', 'grade_point' => '5', 'is_pass' => true]], 'used more than once: f'],
    'above maximum' => [[['label' => 'F', 'min_score' => '0', 'max_score' => '39', 'grade_point' => '0', 'is_pass' => false], ['label' => 'A', 'min_score' => '40', 'max_score' => '100', 'grade_point' => '6', 'is_pass' => true]], 'grade point is above the maximum of 5.00'],
    'more decimals than scores are rounded to' => [[['label' => 'F', 'min_score' => '0', 'max_score' => '39.5', 'grade_point' => '0', 'is_pass' => false], ['label' => 'A', 'min_score' => '40', 'max_score' => '100', 'grade_point' => '5', 'is_pass' => true]], 'more decimals than the 0 scores are rounded to'],
]);

it('refuses classes that overlap, leave a gap, or go above the maximum grade point', function (array $classes, string $problem) {
    expect(implode(' ', app(ValidateGradingScheme::class)->problems(universityScheme(['classification_bands' => $classes]))))->toContain($problem);
})->with([
    'overlap' => [[['kind' => 'final', 'label' => 'Pass', 'min_cgpa' => '1.00', 'max_cgpa' => '2.00'], ['kind' => 'final', 'label' => 'Third', 'min_cgpa' => '2.00', 'max_cgpa' => '3.00']], '"Pass" and "Third" overlap'],
    'gap' => [[['kind' => 'final', 'label' => 'Pass', 'min_cgpa' => '1.00', 'max_cgpa' => '1.49'], ['kind' => 'final', 'label' => 'Third', 'min_cgpa' => '1.60', 'max_cgpa' => '2.39']], 'covers a CGPA between 1.49 and 1.60'],
    'above maximum' => [[['kind' => 'final', 'label' => 'First', 'min_cgpa' => '4.50', 'max_cgpa' => '5.50']], 'goes above the maximum grade point of 5.00'],
]);

it('keeps a confirmation while the values stay the same, and clears it when they change unless confirmed again', function () {
    $admin = schemeAdmin();
    $save = app(SaveGradingScheme::class);
    $scheme = app(CreateGradingSchemeFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::UNIVERSITY_5_POINT, $admin);

    $scheme = $save->handle($admin->school_id, $scheme, universityScheme(['name' => $scheme->name]), confirm: true, user: $admin);
    $confirmedAt = $scheme->confirmed_at;

    expect($scheme->isConfirmed())->toBeTrue()->and($scheme->confirmed_by)->toBe($admin->id);

    // same values (written differently), renamed, box not ticked: still confirmed, same stamp
    $values = universityScheme(['name' => 'Renamed', 'course_total_score' => '100.00']);
    $scheme = $save->handle($admin->school_id, $scheme, $values, confirm: false, user: $admin);

    expect($scheme->confirmed_at->equalTo($confirmedAt))->toBeTrue();

    // a band changed and not confirmed again: no longer confirmed
    $values['bands'][0]['remark'] = 'Failed';
    $scheme = $save->handle($admin->school_id, $scheme, $values, confirm: false, user: $admin);

    expect($scheme->isConfirmed())->toBeFalse()
        ->and($scheme->bands()->where('label', 'F')->value('remark'))->toBe('Failed');
});

it('saves nothing when the values are invalid, and keeps names unique per school', function () {
    $admin = schemeAdmin();
    $save = app(SaveGradingScheme::class);
    $scheme = app(CreateGradingSchemeFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::UNIVERSITY_5_POINT, $admin);

    expect(fn () => $save->handle($admin->school_id, $scheme, universityScheme(['name' => $scheme->name, 'bands' => []]), confirm: true, user: $admin))
        ->toThrow(InvalidArgumentException::class, 'Add at least one grade band.')
        ->and($scheme->bands()->count())->toBe(6)
        ->and(fn () => app(CreateGradingSchemeFromTemplate::class)->handle($admin->school_id, GradingSchemeTemplates::UNIVERSITY_5_POINT, $admin))
        ->toThrow(DomainException::class, 'already has a grading scheme called');

    // another school may use the same name
    $other = schemeAdmin();
    expect(app(CreateGradingSchemeFromTemplate::class)->handle($other->school_id, GradingSchemeTemplates::UNIVERSITY_5_POINT, $other)->name)->toBe($scheme->name);
});

it('lets the Admin manage the school\'s schemes and the Exam Officer only look at them', function () {
    $admin = schemeAdmin();
    $officer = User::factory()->create(['school_id' => $admin->school_id, 'role' => UserRole::ExamOfficer]);
    $scheme = GradingScheme::factory()->create(['school_id' => $admin->school_id]);
    $foreign = GradingScheme::factory()->create();

    expect(Gate::forUser($admin)->allows('update', $scheme))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $foreign))->toBeFalse()
        ->and(Gate::forUser($officer)->allows('view', $scheme))->toBeTrue()
        ->and(Gate::forUser($officer)->allows('view', $foreign))->toBeFalse()
        ->and(Gate::forUser($officer)->allows('update', $scheme))->toBeFalse()
        ->and(Gate::forUser($officer)->allows('create', GradingScheme::class))->toBeFalse();
});
