<?php

namespace Database\Seeders;

use App\Actions\Cbt\ManageAttemptSession;
use App\Actions\Cbt\SaveCbtAnswers;
use App\Actions\Cbt\StartCbtAttempt;
use App\Actions\Cbt\SubmitCbtAttempt;
use App\Models\AcademicSession;
use App\Models\CbtAttempt;
use App\Models\CbtOption;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * CBTs of Lumix College of Technology in every state, with attempts made
 * through the same actions the students' screens use, so nothing here
 * bypasses the CBT rules. Called by LumixCollegeSeeder, after the courses,
 * lecturers and approved course lists exist.
 *
 *  - closed  Test : CSC201 "CA 1 - Data Structures Quiz" (3 attempts, one timed out)
 *  - closed  Exam : MTH101 "First Semester Examination - Elementary Mathematics I" (3 attempts)
 *  - pending Exam : EEE201 "First Semester Examination - Circuit Theory II"
 *  - pending Test : CVE301 "CA 1 - Structural Analysis"
 *  - draft   Test : PHY101 "CA 1 - Mechanics Basics"
 *  - draft   Exam : CSC301 "First Semester Examination - Operating Systems" (unfinished)
 *  - live    Test : CSC202 "CA 2 - Object-Oriented Programming Test"
 *            (one student mid-attempt, one has submitted, one has not started)
 *
 * Only one CBT can be live in a school, so the live one is approved last and
 * the pending ones need it closed before they can be approved.
 */
class LumixCollegeCbtSeeder extends Seeder
{
    /**
     * Each question: [text, options, correct option index] for multiple
     * choice, or [text, true|false] for true/false.
     *
     * @var array<string, array<int, array<int, mixed>>>
     */
    private const BANK = [
        'CSC201-CA1' => [
            ['Which data structure follows the Last-In, First-Out (LIFO) principle?', ['Stack', 'Queue', 'Linked list', 'Binary tree'], 0],
            ['What is the time complexity of binary search on a sorted array?', ['O(log n)', 'O(n)', 'O(n log n)', 'O(1)'], 0],
            ['A queue removes elements in first-in, first-out order.', true],
            ['Which tree traversal visits the root, then the left subtree, then the right subtree?', ['Preorder', 'Inorder', 'Postorder', 'Level order'], 0],
            ['Array elements are stored in non-contiguous memory locations.', false],
            ['What is the worst-case time complexity of bubble sort?', ['O(n^2)', 'O(n)', 'O(log n)', 'O(n log n)'], 0],
            ['A singly linked list node contains data and what else?', ['A pointer to the next node', 'An array index', 'A hash value', 'A stack frame'], 0],
            ['Every binary tree is a binary search tree.', false],
        ],
        'MTH101-EXAM' => [
            ['Solve for x: 2x + 6 = 14.', ['x = 4', 'x = 3', 'x = 5', 'x = 8'], 0],
            ['What are the roots of x^2 - 5x + 6 = 0?', ['2 and 3', '1 and 6', '-2 and -3', '5 and 1'], 0],
            ['log10(1000) equals 3.', true],
            ['Simplify (x^3)(x^4).', ['x^7', 'x^12', 'x', '2x^7'], 0],
            ['The square root of 144 is 14.', false],
            ['If f(x) = 3x + 2, what is f(4)?', ['14', '12', '10', '18'], 0],
            ['What is the sum of the first five natural numbers?', ['15', '10', '20', '25'], 0],
            ['A quadratic equation can have at most two real roots.', true],
        ],
        'CSC202-CA2' => [
            ['Which OOP principle hides the internal details of an object?', ['Encapsulation', 'Inheritance', 'Polymorphism', 'Recursion'], 0],
            ['What is a blueprint for creating objects called?', ['Class', 'Method', 'Variable', 'Package'], 0],
            ['A subclass can inherit properties and methods from a superclass.', true],
            ['Which concept lets one interface have many implementations?', ['Polymorphism', 'Abstraction', 'Compilation', 'Encapsulation'], 0],
            ['What special method runs when an object is created?', ['Constructor', 'Destructor', 'Getter', 'Iterator'], 0],
            ['An abstract class can be instantiated directly.', false],
            ['Which keyword creates a new object in Java and PHP?', ['new', 'make', 'create', 'object'], 0],
            ['Which of these is an example of method overriding?', ['A subclass redefines a method of its parent', 'Two methods with the same name and different parameters in one class', 'A class with no methods', 'A private variable'], 0],
            ['Encapsulation is achieved by keeping properties private and exposing public accessors.', true],
            ['Which OOP concept lets a class reuse the properties of another class?', ['Inheritance', 'Encapsulation', 'Polymorphism', 'Abstraction'], 0],
        ],
        'EEE201-EXAM' => [
            ['What is the SI unit of capacitance?', ['Farad', 'Henry', 'Ohm', 'Tesla'], 0],
            ['Which equation expresses Ohm\'s law?', ['V = IR', 'P = IV^2', 'V = I/R', 'R = VI'], 0],
            ['An inductor opposes changes in current.', true],
            ['What is the total resistance of two 10 ohm resistors in parallel?', ['5 ohms', '20 ohms', '10 ohms', '1 ohm'], 0],
            ['In a series circuit the current is different in each component.', false],
            ['What is the time constant of an RC circuit?', ['R x C', 'R / C', 'C / R', 'R + C'], 0],
        ],
        'CVE301-CA1' => [
            ['Which structural member mainly resists bending?', ['Beam', 'Tie rod', 'Footing', 'Curtain wall'], 0],
            ['What is the SI unit of bending moment?', ['kN.m', 'kN', 'm^2', 'Pa'], 0],
            ['A simply supported beam is fixed at both ends.', false],
            ['A statically determinate structure can be analysed using which of these?', ['Equilibrium equations alone', 'Finite element software only', 'Material tests', 'Load tests'], 0],
            ['Shear force acts parallel to the cross-section of a member.', true],
            ['In which direction does the reaction at a roller support act?', ['Perpendicular to the support surface', 'Along the beam', 'In any direction', 'Only horizontally'], 0],
        ],
        'PHY101-CA1' => [
            ['What is the SI unit of force?', ['Newton', 'Joule', 'Watt', 'Pascal'], 0],
            ['What is the approximate acceleration due to gravity on Earth?', ['9.8 m/s^2', '98 m/s^2', '0.98 m/s^2', '1 m/s^2'], 0],
            ['Velocity is a scalar quantity.', false],
            ['Newton\'s first law of motion is also called the law of what?', ['Inertia', 'Acceleration', 'Action and reaction', 'Gravitation'], 0],
            ['Mass and weight are the same thing.', false],
        ],
        'CSC301-EXAM' => [
            ['Which of these is NOT an operating system?', ['Oracle Database', 'Linux', 'Windows', 'macOS'], 0],
            ['A process is a program in execution.', true],
            ['Which CPU scheduling algorithm gives each process a fixed time slice?', ['Round Robin', 'First Come First Served', 'Shortest Job First', 'Priority scheduling'], 0],
        ],
    ];

    public function run(): void
    {
        $school = School::query()->where('slug', 'lumix-college-of-technology')->firstOrFail();
        $session = AcademicSession::currentFor($school->id);
        $officer = User::query()->where('school_id', $school->id)->whereHas('roles', fn ($roles) => $roles->where('name', 'Exam Officer'))->firstOrFail();

        // 1. closed Test: three attempts, one of them timed out
        $closedTest = $this->cbt($school, $session, 'CSC201', 'CA 1 - Data Structures Quiz', 'test', 30, 20, 'CSC201-CA1');
        $this->goLive($closedTest, $officer);
        $students = $this->approvedStudents('CSC', '200L', $closedTest);
        $this->attempt($closedTest, $students[0], [1, 1, 1, 1, 1, 1, 1, 1]);
        $this->attempt($closedTest, $students[1], [1, 1, 0, 1, 1, 0, 1, 0]);
        $this->attempt($closedTest, $students[2], [1, 0, 1, 1], timedOut: true);
        $this->closeInThePast($closedTest, $officer, daysAgo: 4);

        // 2. closed Exam: three attempts
        $closedExam = $this->cbt($school, $session, 'MTH101', 'First Semester Examination - Elementary Mathematics I', 'exam', 60, 70, 'MTH101-EXAM');
        $this->goLive($closedExam, $officer);
        $students = $this->approvedStudents('MTH', '100L', $closedExam);
        $this->attempt($closedExam, $students[0], [1, 1, 1, 0, 1, 1, 1, 1]);
        $this->attempt($closedExam, $students[1], [1, 0, 1, 1, 0, 1, 0, 1]);
        $this->attempt($closedExam, $students[2], [0, 0, 1, 1, 1, 0, 1, 0]);
        $this->closeInThePast($closedExam, $officer, daysAgo: 2);

        // 3. waiting for the Exam Officer
        $this->cbt($school, $session, 'EEE201', 'First Semester Examination - Circuit Theory II', 'exam', 60, 70, 'EEE201-EXAM')->submitForReview();
        $this->cbt($school, $session, 'CVE301', 'CA 1 - Structural Analysis', 'test', 30, 20, 'CVE301-CA1')->submitForReview();

        // 4. drafts (one complete, one still being written)
        $this->cbt($school, $session, 'PHY101', 'CA 1 - Mechanics Basics', 'test', 20, 20, 'PHY101-CA1');
        $this->cbt($school, $session, 'CSC301', 'First Semester Examination - Operating Systems', 'exam', 90, 70, 'CSC301-EXAM');

        // 5. the live Test, last (one live CBT per school)
        $live = $this->cbt($school, $session, 'CSC202', 'CA 2 - Object-Oriented Programming Test', 'test', 120, 20, 'CSC202-CA2', ['shuffle_questions' => true, 'shuffle_options' => true]);
        $this->goLive($live, $officer);
        $students = $this->approvedStudents('CSC', '200L', $live);
        $this->attempt($live, $students[0], [1, 1, 1, 1], submit: false);   // in progress: 4 of 10 answered
        $this->attempt($live, $students[1], [1, 1, 0, 1, 1, 1, 0, 1, 1, 1]); // submitted
        // $students[2] has not started
    }

    /**
     * Creates the CBT as the course's lecturer, with its questions.
     *
     * @param  array<string, mixed>  $extra
     */
    private function cbt(School $school, AcademicSession $session, string $courseCode, string $title, string $type, int $minutes, int $maxScore, string $bankKey, array $extra = []): CbtTest
    {
        $course = Course::query()->where('school_id', $school->id)->where('code', $courseCode)->firstOrFail();
        $lecturer = $course->lecturersForSession($session)->orderBy('users.id')->firstOrFail();

        $cbt = CbtTest::create([
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'created_by' => $lecturer->id,
            'title' => $title,
            'type' => $type,
            'duration_minutes' => $minutes,
            'max_score' => $maxScore,
            'status' => CbtTest::DRAFT,
        ] + $extra);

        foreach (self::BANK[$bankKey] as $order => $item) {
            $isTrueFalse = count($item) === 2;
            $question = CbtQuestion::create([
                'cbt_test_id' => $cbt->id,
                'question_text' => $item[0],
                'type' => $isTrueFalse ? 'true_false' : 'mcq',
                'marks' => $isTrueFalse ? 1 : 2,
                'order' => $order,
            ]);

            $options = $isTrueFalse
                ? [['True', $item[1] === true], ['False', $item[1] === false]]
                : collect($item[1])->map(fn (string $text, int $index): array => [$text, $index === $item[2]])->all();

            foreach ($options as $position => [$text, $correct]) {
                CbtOption::create(['cbt_question_id' => $question->id, 'option_text' => $text, 'is_correct' => $correct, 'order' => $position]);
            }
        }

        return $cbt;
    }

    private function goLive(CbtTest $cbt, User $officer): void
    {
        $cbt->submitForReview();
        $cbt->fresh()->approve($officer);
    }

    /**
     * Approved students of a department and level who have the CBT's course
     * on their approved list, in matric order.
     *
     * @return array<int, Student>
     */
    private function approvedStudents(string $departmentCode, string $level, CbtTest $cbt): array
    {
        return Student::query()
            ->where('level', $level)
            ->whereHas('department', fn ($query) => $query->where('code', $departmentCode))
            ->whereHas('courseRegistrations', fn ($query) => $query
                ->where('course_id', $cbt->course_id)
                ->where('academic_session_id', $cbt->academic_session_id)
                ->where('status', 'approved'))
            ->orderBy('matric_number')
            ->get()
            ->all();
    }

    /**
     * One attempt through the real start / save / submit actions.
     *
     * @param  array<int, int>  $correctness  1 = pick the right option, 0 = a wrong one, for the first N questions
     */
    private function attempt(CbtTest $cbt, Student $student, array $correctness, bool $submit = true, bool $timedOut = false): CbtAttempt
    {
        $attempt = app(StartCbtAttempt::class)->handle($student, $cbt, '127.0.0.1', 'Seeder');
        $token = app(ManageAttemptSession::class)->open($attempt);

        $questions = $cbt->questions()->with('options')->orderBy('order')->get();
        $answers = [];

        foreach ($correctness as $index => $isCorrect) {
            $question = $questions[$index];
            $option = $question->options->firstWhere('is_correct', (bool) $isCorrect) ?? $question->options->first();
            $answers[] = ['question_id' => $question->id, 'option_id' => $option->id, 'revision' => 1, 'flagged' => false];
        }

        app(SaveCbtAnswers::class)->handle($attempt, $token, $answers);

        if ($timedOut) {
            $attempt->fresh()->finalize(auto: true, reason: 'time_expired');
        } elseif ($submit) {
            app(SubmitCbtAttempt::class)->handle($attempt->fresh(), $token, collect($answers)->pluck('revision', 'question_id')->all());
        } else {
            // leave the attempt open but unlocked, so the student can continue it from any window
            app(ManageAttemptSession::class)->release($attempt->fresh(), $token);
        }

        return $attempt->fresh();
    }

    /**
     * Closes the CBT, then dates it (and its attempts) some days back, so the
     * lists read like real history instead of "a minute ago".
     */
    private function closeInThePast(CbtTest $cbt, User $officer, int $daysAgo): void
    {
        $cbt->fresh()->close($officer);

        $opens = now()->subDays($daysAgo)->setTime(9, 0);
        $cbt->update(['starts_at' => $opens, 'ends_at' => $opens->addHours(3)]);

        $cbt->attempts()->orderBy('id')->get()->each(function (CbtAttempt $attempt, int $index) use ($cbt, $opens): void {
            $started = $opens->addMinutes(5 + $index * 7);
            $took = $attempt->finalized_reason === 'time_expired' ? $cbt->duration_minutes : max(8, intdiv($cbt->duration_minutes * 2, 3));

            DB::table('cbt_attempts')->where('id', $attempt->id)->update([
                'started_at' => $started,
                'expires_at' => $started->addMinutes($cbt->duration_minutes),
                'submitted_at' => $started->addMinutes($took),
            ]);
        });
    }
}
