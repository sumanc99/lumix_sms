<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\School;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds every school's courses from its existing faculty/department structure:
 *
 *  - each department's own courses (levels 100-400, two per semester),
 *  - 1-3 shared electives per faculty, listed for that faculty's departments,
 *  - 2 school-wide electives per school, open to every department.
 *
 * A shared elective is one row linked to the departments that may take it -
 * never a copy per department - and everything is created inside its own
 * school. Courses are looked up by (school, code) and never overwritten, so
 * the seeder is safe to re-run and leaves hand-made courses alone. Run
 * LevelSeeder first: courses need their school's levels.
 */
class CourseSeeder extends Seeder
{
    /**
     * Department name (lower case) => level => four course titles. The first
     * two run in the first semester, the last two in the second.
     *
     * @var array<string, array<int, array<int, string>>>
     */
    private const DEPARTMENT_COURSES = [
        'computer science' => [
            100 => ['Introduction to Computer Science', 'Programming Fundamentals', 'Digital Logic and Computer Systems', 'Computer Applications and Ethics'],
            200 => ['Data Structures and Algorithms', 'Object-Oriented Programming', 'Computer Architecture and Organisation', 'Discrete Structures'],
            300 => ['Operating Systems', 'Database Management Systems', 'Software Engineering', 'Computer Networks'],
            400 => ['Artificial Intelligence', 'Compiler Construction', 'Information Security', 'Final Year Project'],
        ],
        'mathematics' => [
            100 => ['Elementary Mathematics I (Algebra)', 'Elementary Mathematics II (Calculus)', 'Vectors and Geometry', 'Introduction to Statistics'],
            200 => ['Linear Algebra I', 'Real Analysis I', 'Ordinary Differential Equations', 'Mathematical Methods I'],
            300 => ['Complex Analysis', 'Abstract Algebra', 'Numerical Analysis', 'Probability Theory'],
            400 => ['Functional Analysis', 'Topology', 'Mathematical Modelling', 'Final Year Project'],
        ],
        'physics' => [
            100 => ['General Physics I (Mechanics)', 'General Physics II (Electricity and Magnetism)', 'Physics Practical I', 'Introduction to Thermal Physics'],
            200 => ['Classical Mechanics', 'Electromagnetism', 'Waves and Optics', 'Physics Practical II'],
            300 => ['Quantum Mechanics I', 'Thermodynamics and Statistical Physics', 'Solid State Physics', 'Electronics'],
            400 => ['Nuclear Physics', 'Atmospheric Physics', 'Advanced Physics Laboratory', 'Final Year Project'],
        ],
        'civil engineering' => [
            100 => ['Introduction to Engineering', 'Engineering Drawing', 'Engineering Mathematics I', 'Workshop Practice'],
            200 => ['Strength of Materials', 'Fluid Mechanics', 'Engineering Surveying', 'Engineering Mathematics II'],
            300 => ['Structural Analysis', 'Soil Mechanics', 'Hydraulics and Hydrology', 'Reinforced Concrete Design'],
            400 => ['Highway and Transportation Engineering', 'Water Supply and Wastewater Engineering', 'Construction Management', 'Final Year Project'],
        ],
        'mechanical engineering' => [
            100 => ['Introduction to Mechanical Engineering', 'Engineering Drawing', 'Engineering Mathematics I', 'Workshop Technology'],
            200 => ['Engineering Thermodynamics', 'Mechanics of Machines', 'Materials Science', 'Fluid Mechanics I'],
            300 => ['Heat Transfer', 'Machine Design', 'Manufacturing Processes', 'Control Systems'],
            400 => ['Internal Combustion Engines', 'Refrigeration and Air Conditioning', 'Industrial Management', 'Final Year Project'],
        ],
        'electrical engineering' => [
            100 => ['Introduction to Electrical Engineering', 'Circuit Theory I', 'Engineering Mathematics I', 'Electrical Workshop Practice'],
            200 => ['Circuit Theory II', 'Electromagnetic Fields', 'Analogue Electronics', 'Digital Electronics'],
            300 => ['Electrical Machines', 'Signals and Systems', 'Power Systems', 'Control Engineering'],
            400 => ['Power Electronics', 'Communication Systems', 'High Voltage Engineering', 'Final Year Project'],
        ],
        'history' => [
            100 => ['Introduction to History', 'African History to 1800', 'Ancient Civilisations', 'Historical Methods and Sources'],
            200 => ['History of West Africa', 'European History 1500-1900', 'Islam in Africa', 'Historiography'],
            300 => ['Colonialism in Africa', 'Nationalism and Decolonisation', 'Economic History of Africa', 'History of International Relations'],
            400 => ['Post-Colonial African States', 'Oral Tradition and History', 'Themes in World History', 'Long Essay'],
        ],
        'english language' => [
            100 => ['Introduction to English Grammar', 'Introduction to Literature', 'Phonetics and Phonology', 'Study Skills and Academic Writing'],
            200 => ['English Syntax', 'Introduction to Poetry', 'African Prose Fiction', 'Introduction to Linguistics'],
            300 => ['Semantics and Pragmatics', 'Drama and Theatre', 'Discourse Analysis', 'Literary Criticism'],
            400 => ['Sociolinguistics', 'Postcolonial Literature', 'Stylistics', 'Long Essay'],
        ],
        'philosophy' => [
            100 => ['Introduction to Philosophy', 'Logic I', 'Introduction to Ethics', 'History of Ancient Philosophy'],
            200 => ['Epistemology', 'Metaphysics', 'Political Philosophy', 'Modern Philosophy'],
            300 => ['Philosophy of Science', 'Philosophy of Mind', 'African Philosophy', 'Symbolic Logic'],
            400 => ['Existentialism and Phenomenology', 'Philosophy of Religion', 'Contemporary Philosophy', 'Long Essay'],
        ],
    ];

    /**
     * Titles for any department not listed above; {name} is the department name.
     *
     * @var array<int, array<int, string>>
     */
    private const GENERIC_DEPARTMENT_COURSES = [
        100 => ['Introduction to {name}', 'Foundations of {name}', '{name} Practical I', 'Academic Writing for {name}'],
        200 => ['Principles of {name}', '{name} Methods I', '{name} Practical II', 'Quantitative Methods for {name}'],
        300 => ['Advanced {name}', '{name} Methods II', '{name} in Practice', 'Research Methods in {name}'],
        400 => ['Contemporary Issues in {name}', 'Professional Practice in {name}', 'Special Topics in {name}', 'Final Year Project'],
    ];

    /**
     * Faculty name (lower case) => code prefix and shared electives as
     * [number, title, level, semester, credit units].
     *
     * @var array<string, array{prefix: string, electives: array<int, array{0: int, 1: string, 2: int, 3: string, 4: int}>}>
     */
    private const FACULTY_ELECTIVES = [
        'faculty of science' => ['prefix' => 'SCI', 'electives' => [
            [201, 'Scientific Writing and Communication', 200, 'first', 2],
            [301, 'Research Methods in the Sciences', 300, 'first', 3],
            [302, 'Introduction to Scientific Computing', 300, 'second', 3],
        ]],
        'faculty of engineering' => ['prefix' => 'EGR', 'electives' => [
            [202, 'Technical Report Writing', 200, 'second', 2],
            [301, 'Engineering Economics', 300, 'first', 3],
            [302, 'Project Management for Engineers', 300, 'second', 2],
        ]],
        'faculty of arts' => ['prefix' => 'ART', 'electives' => [
            [201, 'Introduction to Cultural Studies', 200, 'first', 2],
            [302, 'Research and Writing in the Humanities', 300, 'second', 3],
        ]],
    ];

    /**
     * Shared electives for a faculty that is not listed above.
     *
     * @var array<int, array{0: int, 1: string, 2: int, 3: string, 4: int}>
     */
    private const GENERIC_FACULTY_ELECTIVES = [
        [201, 'Professional Communication', 200, 'second', 2],
        [301, 'Research Methods', 300, 'first', 3],
    ];

    /**
     * Electives open to every department of a school.
     *
     * @var array<int, array{0: string, 1: string, 2: int, 3: string, 4: int}>
     */
    private const SCHOOL_ELECTIVES = [
        ['GST208', 'Entrepreneurship and Small Business Development', 200, 'first', 2],
        ['GST310', 'Leadership, Ethics and Civic Responsibility', 300, 'second', 2],
    ];

    public function run(): void
    {
        School::query()->each(function (School $school): void {
            $levels = Level::optionsForSchool($school->id);

            $school->faculties()->with('departments')->orderBy('name')->each(function (Faculty $faculty) use ($school, $levels): void {
                foreach ($faculty->departments as $department) {
                    $this->seedDepartmentCourses($school, $department, $levels);
                }

                $this->seedFacultyElectives($school, $faculty, $levels);
            });

            $this->seedSchoolElectives($school, $levels);
        });
    }

    /**
     * @param  array<string, string>  $levels  level names keyed by code
     */
    private function seedDepartmentCourses(School $school, Department $department, array $levels): void
    {
        $prefix = $this->departmentPrefix($department);
        $catalog = self::DEPARTMENT_COURSES[Str::lower($department->name)] ?? $this->genericCatalog($department);

        foreach ($catalog as $level => $titles) {
            if (! isset($levels["{$level}L"])) {
                continue;
            }

            foreach ($titles as $index => $title) {
                $this->createCourse($school, [
                    'department_id' => $department->id,
                    'code' => $prefix.($level / 100).str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                    'title' => $title,
                    'level_code' => "{$level}L",
                    'semester' => $index < 2 ? 'first' : 'second',
                    'credit_units' => $index === 3 ? 2 : 3,
                    'is_elective' => false,
                ]);
            }
        }
    }

    /**
     * @param  array<string, string>  $levels
     */
    private function seedFacultyElectives(School $school, Faculty $faculty, array $levels): void
    {
        $config = self::FACULTY_ELECTIVES[Str::lower($faculty->name)] ?? [
            'prefix' => $this->facultyPrefix($faculty),
            'electives' => self::GENERIC_FACULTY_ELECTIVES,
        ];

        foreach ($config['electives'] as [$number, $title, $level, $semester, $units]) {
            if (! isset($levels["{$level}L"])) {
                continue;
            }

            $course = $this->createCourse($school, [
                'faculty_id' => $faculty->id,
                'code' => $config['prefix'].$number,
                'title' => $title,
                'level_code' => "{$level}L",
                'semester' => $semester,
                'credit_units' => $units,
            ]);

            if ($course->scope === Course::SCOPE_FACULTY && $course->eligibleDepartments()->doesntExist()) {
                $course->setEligibleDepartments($faculty->departments->pluck('id')->all());
            }
        }
    }

    /**
     * @param  array<string, string>  $levels
     */
    private function seedSchoolElectives(School $school, array $levels): void
    {
        foreach (self::SCHOOL_ELECTIVES as [$code, $title, $level, $semester, $units]) {
            if (! isset($levels["{$level}L"])) {
                continue;
            }

            $this->createCourse($school, [
                'code' => $code,
                'title' => $title,
                'level_code' => "{$level}L",
                'semester' => $semester,
                'credit_units' => $units,
            ]);
        }
    }

    /**
     * Creates the course unless the school already has one with that code.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createCourse(School $school, array $attributes): Course
    {
        return Course::firstOrCreate(
            ['school_id' => $school->id, 'code' => $attributes['code']],
            $attributes + ['is_elective' => true, 'is_cbt' => false],
        );
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function genericCatalog(Department $department): array
    {
        $name = Str::title($department->name);

        return array_map(
            fn (array $titles): array => array_map(fn (string $title): string => str_replace('{name}', $name, $title), $titles),
            self::GENERIC_DEPARTMENT_COURSES,
        );
    }

    private function departmentPrefix(Department $department): string
    {
        return Str::upper(Str::substr(preg_replace('/[^A-Za-z]/', '', $department->code ?: $department->name), 0, 3));
    }

    private function facultyPrefix(Faculty $faculty): string
    {
        $words = preg_split('/\s+/', trim(Str::of($faculty->name)->replaceMatches('/^faculty of\s+/i', '')->toString()));

        return Str::upper(Str::substr(implode('', array_map(fn (string $word): string => Str::substr($word, 0, 1), $words)).'XX', 0, 3));
    }
}
