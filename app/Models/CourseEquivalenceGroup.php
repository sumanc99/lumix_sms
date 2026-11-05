<?php

namespace App\Models;

use Database\Factories\CourseEquivalenceGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Courses that count as the same course when deciding whether a student has
 * repeated one. Changed only through ManageCourseEquivalences, which checks
 * every change and records it with its reason.
 */
class CourseEquivalenceGroup extends Model
{
    /** @use HasFactory<CourseEquivalenceGroupFactory> */
    use HasFactory;

    protected $fillable = ['school_id', 'programme_type', 'name', 'reason', 'created_by'];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_equivalence_group_members')
            ->withPivot('school_id')
            ->withTimestamps()
            ->orderBy('code');
    }

    /**
     * Newest first.
     */
    public function changes(): HasMany
    {
        return $this->hasMany(CourseEquivalenceChange::class)->latest('changed_at')->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
