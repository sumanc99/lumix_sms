<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\School;
use Illuminate\Database\Seeder;

/**
 * Gives every school its academic sessions (one row per semester): two past
 * semesters and the current first semester. Sessions are looked up by
 * (school, name) and never overwritten, and a school that already has a
 * current session keeps it, so the seeder is safe to re-run.
 */
class AcademicSessionSeeder extends Seeder
{
    /**
     * Oldest first, so the last entry is the newest.
     *
     * @var array<int, array{name: string, academic_year: string, semester: string, starts_on: string, ends_on: string}>
     */
    private const SESSIONS = [
        ['name' => '2025/2026 - First Semester', 'academic_year' => '2025/2026', 'semester' => 'first', 'starts_on' => '2025-09-15', 'ends_on' => '2026-01-30'],
        ['name' => '2025/2026 - Second Semester', 'academic_year' => '2025/2026', 'semester' => 'second', 'starts_on' => '2026-02-16', 'ends_on' => '2026-06-30'],
        ['name' => '2026/2027 - First Semester', 'academic_year' => '2026/2027', 'semester' => 'first', 'starts_on' => '2026-09-14', 'ends_on' => '2027-01-29'],
    ];

    public function run(): void
    {
        School::query()->each(function (School $school): void {
            $hasCurrent = AcademicSession::query()->where('school_id', $school->id)->where('is_current', true)->exists();

            foreach (self::SESSIONS as $index => $session) {
                $isNewest = $index === array_key_last(self::SESSIONS);

                AcademicSession::firstOrCreate(
                    ['school_id' => $school->id, 'name' => $session['name']],
                    $session + ['is_current' => $isNewest && ! $hasCurrent],
                );
            }
        });
    }
}
