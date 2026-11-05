<?php

namespace App\Models;

use App\Actions\Results\Engine\Attempt;
use App\Actions\Results\Engine\Scaled;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's result in one course in one session, with a copy of what the
 * course was when it was compiled.
 */
class CourseResult extends Model
{
    protected $fillable = [
        'school_id', 'semester_result_id', 'course_registration_id', 'student_id', 'course_id', 'semester_order', 'repeat_key',
        'course_code', 'course_title', 'department_name', 'course_level_code', 'is_elective', 'is_carryover', 'credit_units',
        'total_score', 'moderation', 'rounded_score', 'grade', 'grade_point', 'is_pass', 'missing_marks',
    ];

    protected $casts = [
        'semester_order' => 'integer',
        'is_elective' => 'boolean',
        'is_carryover' => 'boolean',
        'credit_units' => 'integer',
        'is_pass' => 'boolean',
        'missing_marks' => 'integer',
    ];

    public function semesterResult(): BelongsTo
    {
        return $this->belongsTo(SemesterResult::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CourseRegistration::class, 'course_registration_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * This result as an earlier attempt, for working out later semesters.
     */
    public function toAttempt(): Attempt
    {
        return new Attempt(
            key: $this->repeat_key,
            code: $this->course_code,
            units: $this->credit_units,
            gradePoint: Scaled::parse((string) $this->grade_point, Scaled::POINT),
            isPass: $this->is_pass,
            order: $this->semester_order,
            isElective: $this->is_elective,
        );
    }
}
