<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a course equivalence group, with who made it and why.
 */
class CourseEquivalenceChange extends Model
{
    public const ACTIONS = [
        'created' => 'Group created',
        'added' => 'Course added',
        'removed' => 'Course removed',
        'renamed' => 'Renamed',
        'deleted' => 'Group deleted',
    ];

    public $timestamps = false;

    protected $fillable = [
        'school_id', 'course_equivalence_group_id', 'group_name', 'action', 'course_id', 'course_code',
        'detail', 'reason', 'changed_by', 'user_id', 'changed_at',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CourseEquivalenceGroup::class, 'course_equivalence_group_id');
    }
}
