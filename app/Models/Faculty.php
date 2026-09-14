<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Faculty extends Model
{
    use HasFactory;

    protected $fillable = ['school_id', 'name'];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

//   public function students(): HasManyThrough
// {
//     return $this->hasManyThrough(Student::class, Department::class);
// }

// public function courses(): HasManyThrough
// {
//     return $this->hasManyThrough(Course::class, Department::class);
// }

// public function staff(): HasManyThrough
// {
//     return $this->hasManyThrough(User::class, Department::class);
// }

}