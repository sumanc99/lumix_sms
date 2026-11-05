<?php

namespace App\Models;

use App\Actions\Results\Engine\Attempt;
use App\Actions\Results\Engine\Scaled;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A course a student failed before Lumix and has not passed since; its units
 * and points are already inside the opening balance. Linked to a Lumix course
 * when one matches, so passing that course later counts as the repeat.
 */
class OpeningBalanceFailedCourse extends Model
{
    public const MATCHED = 'matched';

    public const LINKED = 'linked';

    public const OTHER_DEPARTMENT = 'other_department';

    public const AMBIGUOUS = 'ambiguous';

    public const NOT_FOUND = 'not_found';

    public const UNLINKED = 'unlinked';

    public const STATUSES = [
        self::MATCHED => 'Matched',
        self::LINKED => 'Linked by hand',
        self::OTHER_DEPARTMENT => 'Only in another department',
        self::AMBIGUOUS => 'More than one course has this code',
        self::NOT_FOUND => 'No course has this code',
        self::UNLINKED => 'Unlinked by hand',
    ];

    /**
     * Linked to a Lumix course, automatically or by hand.
     */
    public function isLinked(): bool
    {
        return in_array($this->match_status, [self::MATCHED, self::LINKED], true);
    }

    protected $fillable = [
        'school_id', 'opening_balance_id', 'course_code', 'normalised_code', 'credit_units', 'grade_point',
        'course_id', 'match_status', 'candidates', 'linked_by', 'linked_at',
    ];

    protected $casts = [
        'credit_units' => 'integer',
        'candidates' => 'array',
        'linked_at' => 'datetime',
    ];

    /**
     * "gst 101" and "GST101" are the same code.
     */
    public static function normalise(string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/', '', $code) ?? '');
    }

    public function openingBalance(): BelongsTo
    {
        return $this->belongsTo(OpeningBalance::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Still outstanding whether or not it is linked; only a linked course
     * shares its repeat key with a Lumix course.
     */
    public function toAttempt(): Attempt
    {
        return new Attempt(
            key: $this->course !== null ? $this->course->repeatKey() : "opening:{$this->id}",
            code: $this->course_code,
            units: $this->credit_units,
            gradePoint: Scaled::parse((string) $this->grade_point, Scaled::POINT),
            isPass: false,
            order: 0,
            isElective: (bool) $this->course?->is_elective,
            fromOpeningBalance: true,
        );
    }
}
