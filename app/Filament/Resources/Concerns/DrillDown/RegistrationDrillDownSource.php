<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use Illuminate\Database\Eloquent\Builder;

/**
 * Groups course lists by their student's faculty, department and level.
 * "Attention" is the number of lists awaiting approval.
 */
class RegistrationDrillDownSource extends DrillDownSource
{
    protected function facultyKey(): string
    {
        return '(select students.faculty_id from students where students.id = course_registration_submissions.student_id)';
    }

    protected function departmentKey(): string
    {
        return '(select students.department_id from students where students.id = course_registration_submissions.student_id)';
    }

    protected function levelKey(): string
    {
        return '(select students.level from students where students.id = course_registration_submissions.student_id)';
    }

    protected function attentionExpression(): ?string
    {
        return "case when course_registration_submissions.status = 'submitted' then 1 else 0 end";
    }

    public function narrow(Builder $query, int $departmentId, string $levelCode): Builder
    {
        return $query->whereHas('student', fn (Builder $students) => $students
            ->where('department_id', $departmentId)
            ->when(
                $levelCode === self::NO_LEVEL,
                fn (Builder $students) => $students->where(fn (Builder $students) => $students->whereNull('level')->orWhere('level', '')),
                fn (Builder $students) => $students->where('level', $levelCode),
            ));
    }
}
