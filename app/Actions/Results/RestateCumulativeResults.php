<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\ClassificationResolver;
use App\Actions\Results\Engine\CumulativeCalculator;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Models\CourseResult;
use App\Models\CumulativeRestatement;
use App\Models\OpeningBalance;
use App\Models\SemesterResult;
use App\Models\User;

/**
 * Works a student's cumulative figures out again for their semesters after a
 * point, each with that semester's own frozen rules, after something earlier
 * changed. A semester's own GPA never changes, only CTCR, CTCE, CTGP, CGPA
 * and standing; every semester that changes is recorded, old and new.
 */
class RestateCumulativeResults
{
    /**
     * @param  ?int  $afterOrder  restate semesters after this semester_order; null restates them all
     * @return int how many semesters changed
     */
    public function forStudent(int $studentId, ?int $afterOrder, string $cause, User $user, ?string $note = null, ?int $compilationId = null): int
    {
        $results = SemesterResult::query()
            ->where('student_id', $studentId)
            ->when($afterOrder !== null, fn ($query) => $query->where('semester_order', '>', $afterOrder))
            ->with('compilation')
            ->orderBy('semester_order')
            ->get();

        if ($results->isEmpty()) {
            return 0;
        }

        $opening = OpeningBalance::query()->where('student_id', $studentId)->with('failedCourses.course')->first()?->toEngine();
        $attempts = CourseResult::query()->where('student_id', $studentId)->orderBy('semester_order')->orderBy('id')->get();
        $changed = 0;

        foreach ($results as $result) {
            $snapshot = PolicySnapshot::fromArray($result->compilation->policy_snapshot);
            $upToHere = $attempts->where('semester_order', '<=', $result->semester_order)->map->toAttempt()->values()->all();
            $totals = (new CumulativeCalculator($snapshot->scale))->totals($opening, $upToHere, $snapshot->repeatPolicy);
            $point = fn (?int $value): ?string => $value === null ? null : Scaled::format($value, Scaled::POINT);
            $same = fn (mixed $stored, ?string $new): bool => $stored === null ? $new === null : $new !== null && Scaled::parse((string) $stored, Scaled::POINT) === Scaled::parse($new, Scaled::POINT);

            $new = [
                'ctcr' => $totals->registeredUnits,
                'ctce' => $totals->earnedUnits,
                'ctgp' => $point($totals->gradePoints),
                'cgpa' => $point($totals->gpa),
            ];

            if ($result->ctcr === $new['ctcr'] && $result->ctce === $new['ctce'] && $same($result->ctgp, $new['ctgp']) && $same($result->cgpa, $new['cgpa'])) {
                continue;
            }

            CumulativeRestatement::create([
                'school_id' => $result->school_id,
                'semester_result_id' => $result->id,
                'cause' => $cause,
                'result_compilation_id' => $compilationId,
                'note' => $note,
                'old_ctcr' => $result->ctcr,
                'old_ctce' => $result->ctce,
                'old_ctgp' => $result->ctgp,
                'old_cgpa' => $result->cgpa,
                'new_ctcr' => $new['ctcr'],
                'new_ctce' => $new['ctce'],
                'new_ctgp' => $new['ctgp'],
                'new_cgpa' => $new['cgpa'],
                'by' => $user->name,
                'user_id' => $user->id,
                'restated_at' => now(),
            ]);

            $result->update([
                ...$new,
                'standing' => $totals->gpa === null ? null : (new ClassificationResolver)->resolve($snapshot->classes, $totals->gpa, 'standing')?->label,
            ]);

            $changed++;
        }

        return $changed;
    }
}
