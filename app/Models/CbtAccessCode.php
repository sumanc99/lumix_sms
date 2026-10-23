<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\CbtAccessCodeFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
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

    protected const ALREADY_ACTIVATED_MESSAGE = 'This code has already been used to start an attempt, so %s. Use "Reset session lock" or "Allow retake" instead.';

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
     * Marks the code used by the attempt it just unlocked - but only after
     * an independent, freshly-locked re-check of the submitted plaintext
     * against whatever is currently in the database, rather than trusting
     * VerifyCbtAccessCode's earlier judgment. That earlier check and this
     * activation are necessarily two separate requests/transactions, and in
     * between them the code can be rotated - most notably, an Exam Officer
     * granting a retake (CbtAttempt::allowRetake()) resets it to a new one.
     * Re-verifying here, right before the write, is what actually makes a
     * stale code (one entered before, but activated after, a retake reset
     * it) fail instead of silently unlocking the reopened attempt.
     *
     * Returns false - a no-op, no exception - when the code is already
     * activated for this exact attempt (a harmless replayed/duplicate
     * request), and when the fresh re-check fails for any other reason the
     * caller should treat that as a refusal.
     */
    public function activate(CbtAttempt $attempt, ?string $ip, ?string $userAgent, string $input): bool
    {
        return DB::transaction(function () use ($attempt, $ip, $userAgent, $input): bool {
            $fresh = self::query()->whereKey($this->id)->lockForUpdate()->first();

            if ($fresh === null) {
                return false;
            }

            if ($fresh->status !== self::ISSUED) {
                // already activated/used - fine only if it was this exact attempt (a harmless repeat)
                return $fresh->attempt_id === $attempt->id;
            }

            if (! $fresh->isCorrect($input)) {
                return false;
            }

            $fresh->update([
                'status' => self::ACTIVATED,
                'attempt_id' => $attempt->id,
                'activated_at' => now(),
                'activated_ip' => $ip,
                'activated_user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
            ]);

            $fresh->cbtTest->recordEvent('access_code_activated', null, null, null, null, [
                'student_id' => $fresh->student_id,
                'cbt_access_code_id' => $fresh->id,
            ]);

            return true;
        });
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
     * Safe to call concurrently for the same student (e.g. two overlapping
     * bulk-issue runs, or a bulk-issue racing a retake's own issueFor()
     * fallback): a losing insert is retried against the row the winner just
     * created, instead of surfacing a unique-constraint violation.
     *
     * @return array{code: self, plaintext: string}|null null if the student
     *                                                   already has an activated/used code (nothing to do)
     */
    public static function issueFor(CbtTest $cbt, Student $student, User $by, ?CarbonInterface $expiresAt): ?array
    {
        try {
            return self::issueOrTopUp($cbt, $student, $by, $expiresAt);
        } catch (UniqueConstraintViolationException) {
            return self::issueOrTopUp($cbt, $student, $by, $expiresAt);
        }
    }

    /**
     * @return array{code: self, plaintext: string}|null
     */
    protected static function issueOrTopUp(CbtTest $cbt, Student $student, User $by, ?CarbonInterface $expiresAt): ?array
    {
        $existing = self::query()->where('cbt_test_id', $cbt->id)->where('student_id', $student->id)->first();

        if ($existing !== null && in_array($existing->status, [self::ACTIVATED, self::USED], true)) {
            return null;
        }

        $plaintext = self::generatePlaintext();

        $accessCode = $existing ?? new self([
            'cbt_test_id' => $cbt->id,
            'student_id' => $student->id,
        ]);

        $accessCode->fill(self::freshlyIssuedAttributes($plaintext) + [
            'issued_by' => $by->id,
            'issued_at' => now(),
            'expires_at' => $expiresAt,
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
            throw new DomainException(sprintf(self::ALREADY_ACTIVATED_MESSAGE, 'it cannot be regenerated'));
        }

        $plaintext = self::generatePlaintext();
        $this->update(self::freshlyIssuedAttributes($plaintext));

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

        $this->update(self::freshlyIssuedAttributes($plaintext) + [
            'activated_at' => null,
            'activated_ip' => null,
            'activated_user_agent' => null,
            'used_at' => null,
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
            throw new DomainException(sprintf(self::ALREADY_ACTIVATED_MESSAGE, 'revoking it now would not stop that attempt'));
        }

        $this->update([
            'status' => self::REVOKED,
            'revoked_by' => $by->id,
            'revoked_at' => now(),
            'revoke_reason' => $reason,
        ]);
    }

    /**
     * The fields that make this row read as a fresh, usable code: a new
     * hash, reset to issued, failure count and any revocation cleared.
     * Shared by first issuance, regeneration and a retake's reset, so the
     * three can never quietly drift into producing different "issued" states.
     *
     * @return array<string, mixed>
     */
    protected static function freshlyIssuedAttributes(string $plaintext): array
    {
        return [
            'code_hash' => Hash::make($plaintext),
            'status' => self::ISSUED,
            'fail_count' => 0,
            'revoked_by' => null,
            'revoked_at' => null,
            'revoke_reason' => null,
        ];
    }
}
