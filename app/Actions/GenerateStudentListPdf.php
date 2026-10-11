<?php

namespace App\Actions;

use App\Models\Department;
use App\Models\Level;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds the printable student list for one department and level. It only
 * formats what it is given: the caller passes a student query that is
 * already limited to the right school, department and level, so this class
 * can never widen access. The school's name and logo come from its record.
 */
class GenerateStudentListPdf
{
    /**
     * @param  Builder<Student>  $students  already scoped to the department and level
     */
    public function handle(Builder $students, Department $department, string $levelName): DomPdf
    {
        return Pdf::loadView('pdf.student-list', $this->viewData($students, $department, $levelName))
            ->setPaper('a4')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }

    /**
     * @param  Builder<Student>  $students
     * @return array<string, mixed>
     */
    public function viewData(Builder $students, Department $department, string $levelName): array
    {
        $school = $department->school;

        return [
            'schoolName' => $school->name,
            'logo' => $school->logoDataUri(),
            'departmentName' => $department->labelWithProgramme(),
            'levelName' => $levelName,
            'students' => $students->reorder()->orderBy('name')->get(['id', 'name', 'matric_number']),
            'printedOn' => now()->format('j F Y'),
        ];
    }

    public static function fileName(Department $department, string $levelName): string
    {
        return str("student-list {$department->labelWithProgramme()} {$levelName}")->slug()->append('.pdf')->toString();
    }
}
