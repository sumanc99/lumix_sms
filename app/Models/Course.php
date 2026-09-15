<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    /** @use HasFactory<\Database\Factories\CourseFactory> */
    use HasFactory;

    protected $fillable = [
        'school_id',
        'department_id',
        'code',
        'title',
        'credit_units',
        'is_cbt',
    ];

    protected $casts = [
        'is_cbt' => 'boolean',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Many-to-many: a lecturer can be assigned multiple courses.
     */
    // public function lecturers(): BelongsToMany
    // {
    //     return $this->belongsToMany(User::class, 'course_lecturer');
    // }

    // public function registrations(): HasMany
    // {
    //     return $this->hasMany(CourseRegistration::class);
    // }

    // public function cbtTests(): HasMany
    // {
    //     return $this->hasMany(CbtTest::class);
    // }
}