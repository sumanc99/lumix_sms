<?php

namespace App\Models;

use App\Actions\Results\Engine\Attempt;
use App\Actions\Results\Engine\OpeningBalance as EngineOpeningBalance;
use App\Actions\Results\Engine\Scaled;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A continuing student's results from before Lumix, as totals: what their
 * cumulative results start from. Written only by the opening-balance actions,
 * which check it and record every change.
 */
class OpeningBalance extends Model
{
    protected $fillable = [
        'school_id', 'student_id', 'opening_balance_import_id', 'ctcr', 'ctce', 'ctgp', 'issued_cgpa', 'computed_cgpa',
        'cgpa_matches', 'result_policy_version_id', 'mismatch_reviewed_by', 'mismatch_reviewed_at', 'mismatch_note', 'locked_at',
    ];

    protected $casts = [
        'ctcr' => 'integer',
        'ctce' => 'integer',
        'cgpa_matches' => 'boolean',
        'mismatch_reviewed_at' => 'datetime',
        'locked_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function failedCourses(): HasMany
    {
        return $this->hasMany(OpeningBalanceFailedCourse::class)->orderBy('normalised_code');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(OpeningBalanceImport::class, 'opening_balance_import_id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(OpeningBalanceChange::class)->latest('changed_at')->latest('id');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /**
     * The issued CGPA differs from CTGP / CTCR and nobody has looked at it yet:
     * the student's results can't be compiled until someone does.
     */
    public function needsMismatchReview(): bool
    {
        return $this->cgpa_matches === false && $this->mismatch_reviewed_at === null;
    }

    /**
     * The balance as it stands, for the history: decimals written the same
     * way whatever the database returns ("90" or "90.00").
     *
     * @return array<string, mixed>
     */
    public function historyValues(): array
    {
        $point = fn (mixed $value): ?string => $value === null ? null : Scaled::format(Scaled::parse((string) $value, Scaled::POINT), Scaled::POINT);

        return [
            'ctcr' => $this->ctcr,
            'ctce' => $this->ctce,
            'ctgp' => $point($this->ctgp),
            'issued_cgpa' => $point($this->issued_cgpa),
            'computed_cgpa' => $point($this->computed_cgpa),
            'outstanding' => $this->failedCourses()->with('course')->get()->map(fn (OpeningBalanceFailedCourse $course): string => "{$course->course_code} ({$course->credit_units} units, {$point($course->grade_point)})".($course->course !== null ? " → {$course->course->code}" : ''))->all(),
        ];
    }

    /**
     * The balance as the engine counts it.
     */
    public function toEngine(): EngineOpeningBalance
    {
        return new EngineOpeningBalance(
            registeredUnits: $this->ctcr,
            earnedUnits: $this->ctce,
            gradePoints: Scaled::parse((string) $this->ctgp, Scaled::POINT),
            failedCourses: $this->failedCourses->map(fn (OpeningBalanceFailedCourse $course): Attempt => $course->toAttempt())->all(),
        );
    }
}
