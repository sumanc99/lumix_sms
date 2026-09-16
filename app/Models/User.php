<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Override;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'school_id', 'department_id', 'staff_id', 'name', 'email',
        'password', 'gender', 'is_active',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    // The department this user heads, if any (inverse of Department::hod)
    public function headedDepartment(): HasOne
    {
        return $this->hasOne(Department::class, 'hod_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    
    public function canAccessPanel(Panel $panel): bool
    {
       if ($panel->getId() === 'lumix') {
            return $this->roles()
                ->where('name', 'Super Admin')
                ->exists();
        }

        if ($panel->getId() === 'admin') {
            return $this->roles()
                ->where('name', 'Admin')
                ->exists();
        }

        return false;
    }
}