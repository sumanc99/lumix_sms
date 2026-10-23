<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\CbtAccessCodeFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;

/**
 * The one-time access code a student must get from an exam officer in the
 * hall before they can start a CBT. One row per (CBT, student); only its
 * hash is ever stored, the plaintext is shown to the officer once (at issue
 * or regenerate) and never persisted. See VerifyCbtAccessCode for how a
 * student's entry is checked, and CloseCbtSession for how these rows are
 * deleted once the CBT closes.
 */
class CbtAccessCode extends Model
{
    /** @use HasFactory<CbtAccessCodeFactory> */
    use HasFactory;

    public const ISSUED = 'issued';

    public const ACTIVATED = 'activated';

    public const USED = 'used';

    public const REVOKED = 'revoked';

    /**
     * Consecutive wrong entries before the code locks itself and an officer
     * has to regenerate it.
     */
    public const MAX_FAILURES = 5;

    protected $fillable = [
        'cbt_test_id',
        'student_id',
        'code_hash',
        'status',
        'issued_by',
        'issued_at',
        'expires_at',
        'attempt_id',
        'activated_at',
        'activated_ip',
        'activated_user_agent',
        'used_at',
        'fail_count',
        'revoked_by',
        'revoked_at',
        'revoke_reason',
    ];

    protected $hidden = ['code_hash'];

    protected $casts = [
        'issued_at' => 'datetime',
        'expires_at' => 'datetime',
        'activated_at' => 'datetime',
        'used_at' => 'datetime',
        'revoked_at' => 'datetime',
        'fail_count' => 'integer',
    ];

    public function cbtTest(): BelongsTo
    {
        return $this->belongsTo(CbtTest::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(CbtAttempt::class, 'attempt_id');
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function isCorrect(string $input): bool
    {
        return Hash::check($input, $this->code_hash);
    }

    /**
     * A wrong entry. Past MAX_FAILURES the code locks itself (becomes
     * revoked) so continued guessing is refused outright rather than only
     * slowed down - an officer has to regenerate it from there.
     */
    public function recordFailure(): void
    {
        $this->fail_count++;

        if ($this->fail_count >= self::MAX_FAILURES) {
            $this->status = self::REVOKED;
            $this->revoke_reason = 'Too many wrong entries';
            $this->revoked_at = now();
        }

        $this->save();
    }

    /**
     * Marks the code used by the attempt it just unlocked. A no-op (returns
     * false) if another request already activated it first - the race is
     * harmless since StartCbtAttempt's own unique constraint on (cbt_test_id,
     * student_id) already guarantees both requests end up on the same attempt.
     */
    public function activate(CbtAttempt $attempt, ?string $ip, ?string $userAgent): bool
    {
        $updated = self::query()->whereKey($this->id)->where('status', self::ISSUED)->update([
            'status' => self::ACTIVATED,
            'attempt_id' => $attempt->id,
            'activated_at' => now(),
            'activated_ip' => $ip,
            'activated_user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
        ]);

        if ($updated) {
            $this->cbtTest->recordEvent('access_code_activated', null, null, null, null, [
                'student_id' => $this->student_id,
                'cbt_access_code_id' => $this->id,
            ]);
        }

        return (bool) $updated;
    }

    /**
     * An unpredictable 8-character code from an alphabet with the
     * easily-confused characters (0/O, 1/I/L) removed, since it is read
     * aloud and typed under time pressure in an exam hall. 8 characters from
     * this 32-symbol alphabet is 40 bits of entropy - Str::random() cannot
     * be used here since it does not accept a custom alphabet.
     */
    public static function generatePlaintext(): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $code = '';

        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, mb_strlen($alphabet) - 1)];
        }

        return $code;
    }

    /**
     * One usable code per student for a live CBT: creates it if the student
     * has none yet, or - if their existing one has not been activated -
     * gives them a fresh plaintext without touching an already-used code.
     *
     * @return array{code: self, plaintext: string}|null null if the student
     *                                                   already has an activated/used code (nothing to do)
     */
    public static function issueFor(CbtTest $cbt, Student $student, User $by, ?CarbonInterface $expiresAt): ?array
    {
        $existing = self::query()->where('cbt_test_id', $cbt->id)->where('student_id', $student->id)->first();

        if ($existing !== null && $existing->status !== self::ISSUED) {
            return null;
        }

        $plaintext = self::generatePlaintext();

        $accessCode = $existing ?? new self([
            'cbt_test_id' => $cbt->id,
            'student_id' => $student->id,
        ]);

        $accessCode->fill([
            'code_hash' => Hash::make($plaintext),
            'status' => self::ISSUED,
            'issued_by' => $by->id,
            'issued_at' => now(),
            'expires_at' => $expiresAt,
            'fail_count' => 0,
            'revoked_by' => null,
            'revoked_at' => null,
            'revoke_reason' => null,
        ])->save();

        return ['code' => $accessCode, 'plaintext' => $plaintext];
    }

    /**
     * An officer gives the student a new code after losing or mistyping the
     * old one. Refused once the code has already been activated - "Reset
     * session lock" or "Allow retake" are the right tools from there.
     */
    public function regenerate(): string
    {
        if ($this->status !== self::ISSUED && $this->status !== self::REVOKED) {
            throw new DomainException('This code has already been used to start an attempt, so it cannot be regenerated. Use "Reset session lock" or "Allow retake" instead.');
        }

        $plaintext = self::generatePlaintext();

        $this->update([
            'code_hash' => Hash::make($plaintext),
            'status' => self::ISSUED,
            'fail_count' => 0,
            'revoked_by' => null,
            'revoked_at' => null,
            'revoke_reason' => null,
        ]);

        return $plaintext;
    }

    /**
     * A retake is a new sitting, so the code resets regardless of its
     * current status - unlike regenerate(), which an officer uses to fix a
     * lost/mistyped code and which refuses once the code has been activated.
     * This is called from CbtAttempt::allowRetake(), which is itself the
     * authorization.
     */
    public function resetForRetake(): string
    {
        $plaintext = self::generatePlaintext();

        $this->update([
            'code_hash' => Hash::make($plaintext),
            'status' => self::ISSUED,
            'activated_at' => null,
            'activated_ip' => null,
            'activated_user_agent' => null,
            'used_at' => null,
            'fail_count' => 0,
            'revoked_by' => null,
            'revoked_at' => null,
            'revoke_reason' => null,
        ]);

        return $plaintext;
    }

    /**
     * An officer invalidates the code before it is used - for example when
     * a student leaves the hall, or a code may have been seen by someone else.
     */
    public function revoke(User $by, string $reason): void
    {
        if ($this->status === self::ACTIVATED || $this->status === self::USED) {
            throw new DomainException('This code has already been used to start an attempt, so revoking it now would not stop that attempt. Use "Reset session lock" or "Allow retake" instead.');
        }

        $this->update([
            'status' => self::REVOKED,
            'revoked_by' => $by->id,
            'revoked_at' => now(),
            'revoke_reason' => $reason,
        ]);
    }
}
