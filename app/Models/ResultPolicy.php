<?php

namespace App\Models;

use Database\Factories\ResultPolicyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The results rules for a school as a whole (programme_type empty) or for
 * one programme, which takes precedence over the school default. What the
 * rules are lives on its versions.
 */
class ResultPolicy extends Model
{
    /** @use HasFactory<ResultPolicyFactory> */
    use HasFactory;

    public const DEFAULT_SCOPE = 'default';

    protected $fillable = ['school_id', 'programme_type'];

    protected static function booted(): void
    {
        static::saving(function (ResultPolicy $policy): void {
            $policy->scope_key = $policy->programme_type ?? self::DEFAULT_SCOPE;
        });
    }

    /**
     * @return array<string, string> scope key => label, for forms
     */
    public static function scopeOptions(): array
    {
        return [self::DEFAULT_SCOPE => 'School default', ...Department::PROGRAMME_TYPES];
    }

    public function scopeLabel(): string
    {
        return self::scopeOptions()[$this->scope_key] ?? $this->scope_key;
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * Newest first.
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ResultPolicyVersion::class)->orderByDesc('version_number');
    }
}
