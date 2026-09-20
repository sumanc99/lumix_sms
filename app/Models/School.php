<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\Storage;
use Throwable;

class School extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'short_name', 'slug', 'address', 'email',
        'phone', 'logo_path', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * The stored logo as an inline data URI, so a PDF needs no file or
     * network access. Null when there is no logo or its file is missing.
     */
    public function logoDataUri(): ?string
    {
        if (blank($this->logo_path)) {
            return null;
        }

        try {
            $disk = Storage::disk('public');

            if (! $disk->exists($this->logo_path)) {
                return null;
            }

            $mime = $disk->mimeType($this->logo_path);

            return is_string($mime) && str_starts_with($mime, 'image/')
                ? 'data:'.$mime.';base64,'.base64_encode($disk->get($this->logo_path))
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function faculties(): HasMany
    {
        return $this->hasMany(Faculty::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /**
     * Every student enrolled in any department (across all faculties) of this school.
     */
    public function departmentStudents(): HasManyThrough
    {
        return $this->hasManyThrough(Student::class, Department::class);
    }

    public function levels(): HasMany
    {
        return $this->hasMany(Level::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function academicSessions(): HasMany
    {
        return $this->hasMany(AcademicSession::class);
    }
}
