<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded opening-balance file that was imported.
 */
class OpeningBalanceImport extends Model
{
    protected $fillable = ['school_id', 'file_name', 'file_hash', 'balances_count', 'courses_count', 'warnings_count', 'reason', 'uploaded_by'];

    public function balances(): HasMany
    {
        return $this->hasMany(OpeningBalance::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
