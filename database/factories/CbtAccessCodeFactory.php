<?php

namespace Database\Factories;

use App\Models\CbtAccessCode;
use App\Models\CbtTest;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<CbtAccessCode>
 */
class CbtAccessCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cbt_test_id' => CbtTest::factory(),
            'student_id' => Student::factory(),
            'code_hash' => Hash::make('ABCD2345'),
            'status' => CbtAccessCode::ISSUED,
            'issued_by' => User::factory(),
            'issued_at' => now(),
            'expires_at' => null,
            'fail_count' => 0,
        ];
    }

    public function forPlaintext(string $plaintext): static
    {
        return $this->state(['code_hash' => Hash::make($plaintext)]);
    }

    public function activated(): static
    {
        return $this->state(['status' => CbtAccessCode::ACTIVATED, 'activated_at' => now()]);
    }

    public function revoked(): static
    {
        return $this->state(['status' => CbtAccessCode::REVOKED, 'revoked_at' => now()]);
    }
}
