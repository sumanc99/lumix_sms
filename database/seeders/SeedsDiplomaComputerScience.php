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
use App\Models\Department;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The Diploma Computer Science test schools' courses (D1-D3, both
 * semesters) and their CBT exams out of 100, taken by the registered
 * students through the real CBT actions. A seeder using it sets each
 * student's ability in $abilities before running exams.
 */
trait SeedsDiplomaComputerScience
{
    /**
     * The courses of each level and semester: code => [title, credit units,
     * elective, how much easier (+) or harder (-) its exam is, in marks].
     * Each semester has two electives; every student takes one of them.
     *
     * @var array<string, array<string, array<string, array{0: string, 1: int, 2: bool, 3: int}>>>
     */
    protected const COURSES = [
        'D1' => [
            'first' => [
                'COM111' => ['Introduction to Computing', 3, false, 6],
                'COM112' => ['Introduction to Digital Electronics', 3, false, -6],
                'COM113' => ['Introduction to Programming', 3, false, 0],
                'MTH111' => ['Logic and Linear Algebra', 2, false, -10],
                'GNS101' => ['Use of English I', 2, false, 8],
                'COM114' => ['Introduction to Statistics', 2, true, -3],
                'COM115' => ['Computer Workshop Practice', 2, true, 4],
            ],
            'second' => [
                'COM121' => ['Programming Using C', 3, false, -4],
                'COM122' => ['Introduction to the Internet', 2, false, 7],
                'COM123' => ['Computer Hardware Fundamentals', 3, false, 0],
                'MTH121' => ['Calculus', 3, false, -9],
                'GNS102' => ['Communication in English II', 2, false, 6],
                'COM124' => ['Introduction to Database Design', 2, true, -2],
                'COM125' => ['Desktop Publishing', 2, true, 5],
            ],
        ],
        'D2' => [
            'first' => [
                'COM211' => ['Object-Oriented Programming', 3, false, -4],
                'COM212' => ['Systems Analysis and Design', 3, false, 3],
                'COM213' => ['Computer Networks', 3, false, 0],
                'MTH211' => ['Numerical Methods', 2, false, -8],
                'GNS201' => ['Citizenship Education', 2, false, 7],
                'COM214' => ['Web Design', 2, true, 4],
                'COM215' => ['Multimedia Applications', 2, true, 2],
            ],
            'second' => [
                'COM221' => ['Data Structures and Algorithms', 3, false, -6],
                'COM222' => ['Operating Systems', 3, false, -2],
                'COM223' => ['Database Management Systems', 3, false, 0],
                'STA221' => ['Statistical Methods', 2, false, -5],
                'GNS202' => ['Communication in English III', 2, false, 6],
                'COM224' => ['Mobile Application Development', 2, true, 3],
                'COM225' => ['Computer Graphics', 2, true, 1],
            ],
        ],
        'D3' => [
            'first' => [
                'COM311' => ['Software Engineering', 3, false, -2],
                'COM312' => ['Computer Security', 3, false, 2],
                'COM313' => ['Web Programming', 3, false, 0],
                'MTH311' => ['Operations Research', 2, false, -8],
                'GNS301' => ['Entrepreneurship', 2, false, 8],
                'COM314' => ['Introduction to Artificial Intelligence', 2, true, -3],
                'COM315' => ['Cloud Computing Fundamentals', 2, true, 3],
            ],
            'second' => [
                'COM321' => ['Software Project Management', 3, false, 2],
                'COM322' => ['Compiler Construction', 3, false, -7],
                'COM323' => ['Computer Architecture', 3, false, -3],
                'STA321' => ['Quality Control Statistics', 2, false, -4],
                'GNS302' => ['Research Methods', 2, false, 6],
                'COM324' => ['E-Commerce', 2, true, 4],
                'COM325' => ['Network Administration', 2, true, 1],
            ],
        ],
    ];

    /**
     * Marks of each exam question, in question order; they add up to 100,
     * and some of them add up to every multiple of 5 from 0 to 100.
     *
     * @var array<int, int>
     */
    protected const QUESTION_MARKS = [5, 5, 5, 5, 10, 10, 10, 15, 15, 20];

    /**
     * Ten questions per course: [text, options, correct option index] for
     * multiple choice, or [text, true|false] for true/false.
     *
     * @var array<string, array<int, array<int, mixed>>>
     */
    protected const BANK = [
        'COM111' => [
            ['Which of these is an input device?', ['Keyboard', 'Monitor', 'Printer', 'Speaker'], 0],
            ['RAM keeps its contents when the computer is switched off.', false],
            ['What does CPU stand for?', ['Central Processing Unit', 'Central Program Utility', 'Computer Personal Unit', 'Control Processing Utility'], 0],
            ['How many bits make one byte?', ['8', '4', '16', '2'], 0],
            ['An operating system is application software.', false],
            ['Which of these is a secondary storage device?', ['Hard disk', 'Register', 'Cache', 'RAM'], 0],
            ['Which generation of computers introduced the integrated circuit?', ['Third', 'First', 'Second', 'Fifth'], 0],
            ['What is the binary equivalent of decimal 10?', ['1010', '1001', '1100', '0110'], 0],
            ['Which software translates a whole high-level program into machine code before it runs?', ['Compiler', 'Interpreter', 'Assembler', 'Loader'], 0],
            ['Which unit of the CPU performs arithmetic and logical operations?', ['ALU', 'Control unit', 'Register file', 'Memory unit'], 0],
        ],
        'COM112' => [
            ['A logic gate whose output is 1 only when all inputs are 1 is called what?', ['AND', 'OR', 'NOT', 'XOR'], 0],
            ['A NOT gate has two inputs.', false],
            ['What is the base of the hexadecimal number system?', ['16', '8', '10', '2'], 0],
            ['Which gate is known as a universal gate?', ['NAND', 'AND', 'OR', 'XOR'], 0],
            ['In positive logic, a HIGH voltage represents binary 1.', true],
            ['What is the output of an XOR gate when both inputs are 1?', ['0', '1', 'Undefined', 'Same as input'], 0],
            ['Which circuit adds two bits and produces a sum and a carry?', ['Half adder', 'Multiplexer', 'Decoder', 'Flip-flop'], 0],
            ['How many select lines does a 4-to-1 multiplexer need?', ['2', '1', '3', '4'], 0],
            ['Which device stores one bit of data in sequential circuits?', ['Flip-flop', 'Encoder', 'Comparator', 'Full adder'], 0],
            ['What is the simplified form of the Boolean expression A + A·B?', ['A', 'B', 'A·B', 'A + B'], 0],
        ],
        'COM113' => [
            ['What is a step-by-step procedure for solving a problem called?', ['Algorithm', 'Compiler', 'Syntax', 'Variable'], 0],
            ['A variable name may begin with a digit in most programming languages.', false],
            ['Which flowchart symbol represents a decision?', ['Diamond', 'Rectangle', 'Oval', 'Parallelogram'], 0],
            ['Which of these is a loop structure?', ['while', 'if', 'switch', 'return'], 0],
            ['A syntax error is detected when the program is translated.', true],
            ['What is the value of 7 % 3 (remainder)?', ['1', '2', '0', '3'], 0],
            ['Which data type is best for storing a whole number?', ['Integer', 'String', 'Boolean', 'Float'], 0],
            ['What is the result of the expression 2 + 3 * 4?', ['14', '20', '24', '9'], 0],
            ['How many times does a loop from i = 1 to i = 5 (inclusive, step 1) run?', ['5', '4', '6', '1'], 0],
            ['Which error makes a program run but produce wrong results?', ['Logic error', 'Syntax error', 'Compile error', 'Link error'], 0],
        ],
        'MTH111' => [
            ['A proposition that is always true is called what?', ['Tautology', 'Contradiction', 'Contingency', 'Fallacy'], 0],
            ['The negation of "p and q" is "not p and not q".', false],
            ['If p is true and q is false, what is "p or q"?', ['True', 'False', 'Undefined', 'Both'], 0],
            ['What is the order of a matrix with 2 rows and 3 columns?', ['2 x 3', '3 x 2', '6 x 1', '2 x 2'], 0],
            ['Matrix multiplication is always commutative.', false],
            ['What is the determinant of the matrix [[2, 1], [3, 4]]?', ['5', '11', '8', '-5'], 0],
            ['If A is a 2 x 3 matrix and B is a 3 x 4 matrix, what is the order of AB?', ['2 x 4', '3 x 3', '4 x 2', 'Not defined'], 0],
            ['Which statement is the contrapositive of "if p then q"?', ['If not q then not p', 'If q then p', 'If not p then not q', 'p and not q'], 0],
            ['What is the transpose of the row matrix [1 2 3]?', ['A 3 x 1 column matrix', 'A 1 x 3 row matrix', 'A 3 x 3 matrix', 'The same matrix'], 0],
            ['A square matrix with a zero determinant is called what?', ['Singular', 'Identity', 'Diagonal', 'Orthogonal'], 0],
        ],
        'GNS101' => [
            ['Which of these is a noun?', ['Happiness', 'Quickly', 'Beautiful', 'Run'], 0],
            ['A sentence must have a subject and a verb.', true],
            ['Choose the correct spelling.', ['Accommodation', 'Acommodation', 'Accomodation', 'Acomodation'], 0],
            ['What is the plural of "criterion"?', ['Criteria', 'Criterions', 'Criterias', 'Criterion'], 0],
            ['"Their" and "there" mean the same thing.', false],
            ['Choose the correct sentence.', ['She has finished her work.', 'She have finished her work.', 'She finish her work.', 'She has finish her work.'], 0],
            ['What is the antonym of "scarce"?', ['Abundant', 'Rare', 'Few', 'Limited'], 0],
            ['Which part of speech describes a verb?', ['Adverb', 'Adjective', 'Pronoun', 'Preposition'], 0],
            ['Which of these is a compound sentence?', ['I came, and she left.', 'I came.', 'Because I came.', 'Coming home late.'], 0],
            ['What is the main purpose of a topic sentence?', ['To state the main idea of a paragraph', 'To end an essay', 'To list references', 'To ask a question'], 0],
        ],
        'COM114' => [
            ['What is the mean of 2, 4 and 6?', ['4', '6', '12', '2'], 0],
            ['The mode is the value that occurs most often.', true],
            ['What is the median of 3, 7, 1, 9, 5?', ['5', '7', '3', '9'], 0],
            ['Which chart uses slices of a circle to show proportions?', ['Pie chart', 'Histogram', 'Line graph', 'Scatter plot'], 0],
            ['The range of a data set is the highest value minus the lowest value.', true],
            ['What is the range of 4, 10, 2, 8?', ['8', '6', '10', '2'], 0],
            ['What is the probability of getting a head when a fair coin is tossed?', ['1/2', '1/4', '1', '0'], 0],
            ['Which measure of spread is the square root of the variance?', ['Standard deviation', 'Mean deviation', 'Range', 'Mode'], 0],
            ['Data collected directly by the researcher for their own purpose is called what?', ['Primary data', 'Secondary data', 'Census data', 'Grouped data'], 0],
            ['What is the probability of rolling a 6 on a fair six-sided die?', ['1/6', '1/3', '1/2', '6'], 0],
        ],
        'COM115' => [
            ['Which tool is used to check whether a cable conducts electricity?', ['Multimeter', 'Screwdriver', 'Crimper', 'Soldering iron'], 0],
            ['An anti-static wrist strap protects components from electrostatic discharge.', true],
            ['Which component supplies power to the parts of a computer?', ['Power supply unit', 'Motherboard', 'Hard disk', 'Graphics card'], 0],
            ['What type of connector is used on a standard Ethernet cable?', ['RJ45', 'RJ11', 'VGA', 'HDMI'], 0],
            ['It is safe to open a computer case while it is plugged in and switched on.', false],
            ['Where is the BIOS stored?', ['On a chip on the motherboard', 'On the hard disk', 'In RAM', 'On the monitor'], 0],
            ['Which part holds the CPU on the motherboard?', ['Socket', 'Slot', 'Bay', 'Port'], 0],
            ['What does POST stand for when a computer starts?', ['Power-On Self-Test', 'Primary Operating System Test', 'Processor Output State Test', 'Power Output Supply Test'], 0],
            ['Which tool attaches an RJ45 connector to a network cable?', ['Crimping tool', 'Cable tester', 'Wire stripper', 'Pliers'], 0],
            ['What is the first thing to do before replacing a faulty component?', ['Switch off and unplug the computer', 'Remove the hard disk', 'Update the BIOS', 'Format the disk'], 0],
        ],
        'COM121' => [
            ['Which function is the entry point of every C program?', ['main()', 'start()', 'begin()', 'init()'], 0],
            ['C is a case-sensitive language.', true],
            ['Which symbol ends a statement in C?', [';', ':', '.', ','], 0],
            ['Which format specifier prints an integer with printf?', ['%d', '%f', '%c', '%s'], 0],
            ['In C, an array index starts at 1.', false],
            ['Which header file declares printf and scanf?', ['stdio.h', 'stdlib.h', 'math.h', 'string.h'], 0],
            ['What does the & operator give when placed before a variable?', ['Its address', 'Its value', 'Its size', 'Its type'], 0],
            ['Which loop always runs its body at least once?', ['do...while', 'while', 'for', 'None of them'], 0],
            ['What is the value of 10 / 4 when both operands are int in C?', ['2', '2.5', '3', '2.0'], 0],
            ['Which keyword returns control from a function to its caller?', ['return', 'break', 'exit', 'continue'], 0],
        ],
        'COM122' => [
            ['What does WWW stand for?', ['World Wide Web', 'World Web Wide', 'Wide World Web', 'Web World Wide'], 0],
            ['A web browser is used to view web pages.', true],
            ['Which protocol is used to transfer web pages?', ['HTTP', 'FTP', 'SMTP', 'SNMP'], 0],
            ['What does URL stand for?', ['Uniform Resource Locator', 'Universal Routing Link', 'Uniform Routing Locator', 'Universal Resource Link'], 0],
            ['Email can only be sent to one person at a time.', false],
            ['Which of these is a search engine?', ['Google', 'Windows', 'Excel', 'Linux'], 0],
            ['What does ISP stand for?', ['Internet Service Provider', 'Internal System Protocol', 'Internet Security Program', 'Integrated Service Platform'], 0],
            ['Which protocol is used to send email?', ['SMTP', 'HTTP', 'FTP', 'DHCP'], 0],
            ['What is the main language used to structure web pages?', ['HTML', 'C', 'SQL', 'Python'], 0],
            ['What does the "s" in HTTPS indicate?', ['The connection is secure', 'The page is static', 'The site is small', 'The server is shared'], 0],
        ],
        'COM123' => [
            ['Which component is often called the brain of the computer?', ['CPU', 'Hard disk', 'Monitor', 'Keyboard'], 0],
            ['ROM is volatile memory.', false],
            ['Which port is commonly used to connect a flash drive?', ['USB', 'VGA', 'RJ45', 'Audio jack'], 0],
            ['What is the main circuit board of a computer called?', ['Motherboard', 'Daughter board', 'Expansion card', 'Backplane'], 0],
            ['A solid state drive has no moving parts.', true],
            ['Which unit measures CPU clock speed?', ['Hertz', 'Bytes', 'Watts', 'Pixels'], 0],
            ['Which memory is fastest?', ['Registers', 'RAM', 'Hard disk', 'Optical disk'], 0],
            ['What does a heat sink do?', ['Draws heat away from a component', 'Stores data', 'Supplies power', 'Displays output'], 0],
            ['Which bus carries the addresses of memory locations?', ['Address bus', 'Data bus', 'Control bus', 'Power bus'], 0],
            ['Which expansion slot is used by modern graphics cards?', ['PCI Express', 'ISA', 'AGP only', 'IDE'], 0],
        ],
        'MTH121' => [
            ['What is the derivative of x^2?', ['2x', 'x', 'x^2', '2'], 0],
            ['The derivative of a constant is 0.', true],
            ['What is the derivative of 3x?', ['3', '3x', 'x', '0'], 0],
            ['What is the integral of 2x dx?', ['x^2 + C', '2 + C', 'x + C', '2x^2 + C'], 0],
            ['The derivative of sin x is cos x.', true],
            ['What is the limit of 1/x as x tends to infinity?', ['0', '1', 'Infinity', '-1'], 0],
            ['What is the derivative of x^3 - 4x?', ['3x^2 - 4', 'x^2 - 4', '3x - 4', '3x^2'], 0],
            ['What is the derivative of e^x?', ['e^x', 'x e^(x-1)', '1', 'ln x'], 0],
            ['At a maximum point of a smooth curve, the first derivative is what?', ['0', '1', 'Negative', 'Undefined'], 0],
            ['What is the value of the integral of 2x from 0 to 3?', ['9', '6', '3', '18'], 0],
        ],
        'GNS102' => [
            ['Which of these is a formal way to open a letter?', ['Dear Sir', 'Hey there', 'Hi buddy', 'Yo'], 0],
            ['A report should be written in a clear and objective style.', true],
            ['Which punctuation mark ends a question?', ['?', '.', '!', ';'], 0],
            ['What is a synonym of "commence"?', ['Begin', 'End', 'Delay', 'Stop'], 0],
            ['A memo is usually longer than a formal report.', false],
            ['Choose the correct sentence.', ['Each of the students has a book.', 'Each of the students have a book.', 'Each of the student has books.', 'Each students has a book.'], 0],
            ['What is the purpose of the minutes of a meeting?', ['To record what was discussed and decided', 'To invite members', 'To advertise the meeting', 'To pay members'], 0],
            ['Which part of a formal letter states its subject?', ['The heading (subject line)', 'The complimentary close', 'The signature', 'The address'], 0],
            ['What is the antonym of "expand"?', ['Contract', 'Enlarge', 'Extend', 'Grow'], 0],
            ['Which of these is an example of non-verbal communication?', ['A facial expression', 'A letter', 'A phone call', 'A speech'], 0],
        ],
        'COM124' => [
            ['What is a collection of related data organized for easy access called?', ['Database', 'Spreadsheet', 'Compiler', 'Browser'], 0],
            ['A primary key may contain duplicate values.', false],
            ['What is a row in a database table also called?', ['Record', 'Field', 'Key', 'Schema'], 0],
            ['Which language is used to query relational databases?', ['SQL', 'HTML', 'CSS', 'C'], 0],
            ['A foreign key links one table to another.', true],
            ['Which SQL command retrieves data from a table?', ['SELECT', 'INSERT', 'UPDATE', 'DELETE'], 0],
            ['What does DBMS stand for?', ['Database Management System', 'Data Backup Management Service', 'Digital Base Memory System', 'Database Modelling Software'], 0],
            ['What is a column in a database table also called?', ['Field', 'Record', 'Tuple', 'Index'], 0],
            ['Which diagram is commonly used to design a database?', ['Entity-relationship diagram', 'Flowchart', 'Pie chart', 'Gantt chart'], 0],
            ['What is the process of organizing tables to reduce repeated data called?', ['Normalization', 'Compilation', 'Encryption', 'Indexing'], 0],
        ],
        'COM125' => [
            ['What does DTP stand for?', ['Desktop Publishing', 'Data Transfer Protocol', 'Digital Text Processing', 'Document Type Printing'], 0],
            ['A serif font has small strokes at the ends of its letters.', true],
            ['Which of these is a desktop publishing program?', ['Microsoft Publisher', 'Microsoft Excel', 'Notepad', 'Calculator'], 0],
            ['What is the space between lines of text called?', ['Leading', 'Kerning', 'Margin', 'Gutter'], 0],
            ['A landscape page is taller than it is wide.', false],
            ['What is the adjustment of space between two characters called?', ['Kerning', 'Leading', 'Tracking only', 'Padding'], 0],
            ['Which file format keeps a document\'s layout for printing and sharing?', ['PDF', 'TXT', 'CSV', 'EXE'], 0],
            ['What is a reusable page design with set layout and styles called?', ['Template', 'Draft', 'Proof', 'Layer'], 0],
            ['Which colour model is used for commercial printing?', ['CMYK', 'RGB', 'HSV', 'YUV'], 0],
            ['What is the blank space around the edges of a page called?', ['Margin', 'Bleed', 'Gutter', 'Column'], 0],
        ],
        'COM211' => [
            ['Which OOP feature bundles data and the methods that act on it?', ['Encapsulation', 'Iteration', 'Compilation', 'Recursion'], 0],
            ['An object is an instance of a class.', true],
            ['Which keyword lets a class reuse another class in Java?', ['extends', 'imports', 'includes', 'uses'], 0],
            ['Which access modifier hides a member from other classes?', ['private', 'public', 'static', 'final'], 0],
            ['A constructor must have a return type.', false],
            ['What is it called when a subclass provides its own version of a parent method?', ['Overriding', 'Overloading', 'Hiding data', 'Casting'], 0],
            ['Which concept allows one method name with different parameter lists?', ['Overloading', 'Overriding', 'Inheritance', 'Encapsulation'], 0],
            ['What is a class that cannot be instantiated and may have unimplemented methods?', ['Abstract class', 'Final class', 'Static class', 'Inner class'], 0],
            ['Which relationship does inheritance model?', ['Is-a', 'Has-a', 'Uses-a', 'Part-of'], 0],
            ['Which principle says a class should have only one reason to change?', ['Single responsibility', 'Open-closed', 'Liskov substitution', 'Dependency inversion'], 0],
        ],
        'COM212' => [
            ['What is the first phase of the system development life cycle?', ['Preliminary investigation', 'Implementation', 'Maintenance', 'Testing'], 0],
            ['A feasibility study checks whether a proposed system is worth building.', true],
            ['Which diagram shows how data moves through a system?', ['Data flow diagram', 'Pie chart', 'Gantt chart', 'Histogram'], 0],
            ['Which fact-finding technique uses a list of written questions?', ['Questionnaire', 'Observation', 'Prototyping', 'Sampling'], 0],
            ['Maintenance happens before a system is implemented.', false],
            ['Which changeover method runs the old and new systems together for a time?', ['Parallel', 'Direct', 'Phased', 'Pilot'], 0],
            ['Who mainly gathers requirements from users?', ['Systems analyst', 'Network engineer', 'Data entry clerk', 'Technician'], 0],
            ['What does a Gantt chart mainly show?', ['Project tasks over time', 'Data structures', 'Network layout', 'Program logic'], 0],
            ['Which model completes each phase fully before the next begins?', ['Waterfall', 'Spiral', 'Agile', 'Prototyping'], 0],
            ['Which document records what the new system must do?', ['Requirements specification', 'User manual', 'Test log', 'Invoice'], 0],
        ],
        'COM213' => [
            ['What does LAN stand for?', ['Local Area Network', 'Large Area Network', 'Linked Access Node', 'Local Access Node'], 0],
            ['A router connects different networks.', true],
            ['Which device connects computers within one LAN and forwards frames by MAC address?', ['Switch', 'Modem', 'Repeater', 'Firewall'], 0],
            ['How many layers does the OSI model have?', ['7', '4', '5', '9'], 0],
            ['An IPv4 address is 128 bits long.', false],
            ['Which topology connects every device to a central device?', ['Star', 'Bus', 'Ring', 'Mesh'], 0],
            ['Which protocol gives devices IP addresses automatically?', ['DHCP', 'DNS', 'FTP', 'ARP'], 0],
            ['What does DNS do?', ['Translates domain names to IP addresses', 'Encrypts traffic', 'Assigns MAC addresses', 'Sends email'], 0],
            ['Which layer of the OSI model is responsible for routing?', ['Network layer', 'Data link layer', 'Transport layer', 'Session layer'], 0],
            ['Which transport protocol guarantees ordered, reliable delivery?', ['TCP', 'UDP', 'IP', 'ICMP'], 0],
        ],
        'MTH211' => [
            ['Which method finds a root by repeatedly halving an interval?', ['Bisection', 'Simpson', 'Euler', 'Trapezoidal'], 0],
            ['Numerical methods usually give approximate answers.', true],
            ['What is the absolute error if the true value is 10 and the approximation is 9.8?', ['0.2', '0.02', '9.8', '1.2'], 0],
            ['Which method uses the tangent line to approximate a root?', ['Newton-Raphson', 'Bisection', 'Regula falsi', 'Jacobi'], 0],
            ['The trapezoidal rule is used for numerical integration.', true],
            ['Rounded to 2 decimal places, what is 3.14159?', ['3.14', '3.15', '3.1', '3.142'], 0],
            ['Which method solves ordinary differential equations step by step?', ['Euler\'s method', 'Bisection', 'Gauss elimination', 'Lagrange interpolation'], 0],
            ['What is the relative error if the true value is 50 and the error is 5?', ['0.1', '0.5', '5', '0.05'], 0],
            ['Which technique estimates values between known data points?', ['Interpolation', 'Extrapolation', 'Integration', 'Differentiation'], 0],
            ['Which method solves a system of linear equations by reducing it to triangular form?', ['Gaussian elimination', 'Bisection', 'Euler\'s method', 'Simpson\'s rule'], 0],
        ],
        'GNS201' => [
            ['Which document contains the fundamental laws of a country?', ['The constitution', 'A bye-law', 'A gazette', 'A budget'], 0],
            ['Voting in elections is a civic responsibility.', true],
            ['Which arm of government makes laws?', ['Legislature', 'Executive', 'Judiciary', 'Civil service'], 0],
            ['Which arm of government interprets laws?', ['Judiciary', 'Legislature', 'Executive', 'Police'], 0],
            ['Citizens have rights but no duties.', false],
            ['What is the right to hold and express opinions called?', ['Freedom of expression', 'Freedom of movement', 'Right to life', 'Right to property'], 0],
            ['What is the separation of government functions among different arms called?', ['Separation of powers', 'Federalism', 'Democracy', 'Rule of law'], 0],
            ['What principle says no one is above the law?', ['Rule of law', 'Federal character', 'Checks and balances', 'Sovereignty'], 0],
            ['How does a person who is not born a citizen usually become one?', ['Naturalization', 'Taxation', 'Registration of a business', 'Voting'], 0],
            ['Which of these is a duty of a citizen?', ['Paying taxes', 'Ignoring laws', 'Avoiding elections', 'Damaging public property'], 0],
        ],
        'COM214' => [
            ['What does HTML stand for?', ['HyperText Markup Language', 'HighText Machine Language', 'Hyperlink Text Mark Language', 'Home Tool Markup Language'], 0],
            ['CSS is used to style web pages.', true],
            ['Which HTML tag creates a hyperlink?', ['<a>', '<link>', '<href>', '<p>'], 0],
            ['Which tag inserts an image?', ['<img>', '<image>', '<pic>', '<src>'], 0],
            ['HTML is a programming language.', false],
            ['Which CSS property changes the text colour?', ['color', 'font-color', 'text-color', 'foreground'], 0],
            ['Which tag defines the largest heading?', ['<h1>', '<h6>', '<head>', '<header>'], 0],
            ['What makes a layout adapt to different screen sizes?', ['Responsive design', 'Static design', 'Fixed width', 'Image maps'], 0],
            ['Which attribute gives an image a text alternative?', ['alt', 'title', 'src', 'name'], 0],
            ['Which CSS selector targets an element with id="menu"?', ['#menu', '.menu', 'menu', '*menu'], 0],
        ],
        'COM215' => [
            ['Which of these is a multimedia element?', ['Video', 'Keyboard', 'Router', 'Compiler'], 0],
            ['Audio, video and images can all be part of a multimedia presentation.', true],
            ['Which file format is commonly used for compressed audio?', ['MP3', 'DOCX', 'XLSX', 'EXE'], 0],
            ['What does a higher image resolution mean?', ['More pixels', 'Fewer colours', 'Smaller file always', 'Lower quality'], 0],
            ['Lossless compression throws away some of the data.', false],
            ['What is the number of frames shown each second in a video called?', ['Frame rate', 'Bit depth', 'Sample rate', 'Aspect ratio'], 0],
            ['Which image type is made of paths rather than pixels?', ['Vector', 'Bitmap', 'Raster', 'JPEG'], 0],
            ['Which device converts sound into an electrical signal?', ['Microphone', 'Speaker', 'Projector', 'Scanner'], 0],
            ['What is the ratio of a screen\'s width to its height called?', ['Aspect ratio', 'Resolution', 'Refresh rate', 'Contrast'], 0],
            ['Which software is used mainly to edit video?', ['A video editor', 'A spreadsheet', 'A compiler', 'A database'], 0],
        ],
        'COM221' => [
            ['Which data structure uses first-in, first-out order?', ['Queue', 'Stack', 'Tree', 'Graph'], 0],
            ['A linked list can grow while the program runs.', true],
            ['What is the worst-case time of linear search on n items?', ['O(n)', 'O(1)', 'O(log n)', 'O(n^2)'], 0],
            ['Which sorting algorithm repeatedly swaps adjacent items that are out of order?', ['Bubble sort', 'Merge sort', 'Quick sort', 'Heap sort'], 0],
            ['Binary search works on unsorted data.', false],
            ['How many children can a node of a binary tree have at most?', ['2', '1', '3', 'Any number'], 0],
            ['Which structure is used to implement function calls and recursion?', ['Stack', 'Queue', 'Heap', 'Graph'], 0],
            ['What is the average time complexity of merge sort?', ['O(n log n)', 'O(n^2)', 'O(n)', 'O(log n)'], 0],
            ['Which traversal of a binary search tree gives its keys in sorted order?', ['Inorder', 'Preorder', 'Postorder', 'Level order'], 0],
            ['Which data structure is best for looking up values by key in constant average time?', ['Hash table', 'Linked list', 'Stack', 'Queue'], 0],
        ],
        'COM222' => [
            ['Which of these is an operating system?', ['Linux', 'Oracle', 'Photoshop', 'Chrome'], 0],
            ['An operating system manages hardware resources.', true],
            ['What is a program in execution called?', ['Process', 'File', 'Driver', 'Thread pool'], 0],
            ['Which memory technique lets programs use more memory than is physically installed?', ['Virtual memory', 'Cache memory', 'ROM', 'Registers'], 0],
            ['Deadlock can never happen in a multi-process system.', false],
            ['Which scheduling algorithm runs the shortest job first?', ['SJF', 'FCFS', 'Round Robin', 'LIFO'], 0],
            ['What does the kernel do?', ['Manages core system resources', 'Edits documents', 'Browses the web', 'Draws graphics only'], 0],
            ['What is the switching of the CPU from one process to another called?', ['Context switch', 'Paging', 'Booting', 'Spooling'], 0],
            ['Which condition is necessary for deadlock?', ['Circular wait', 'Pre-emption', 'Single process', 'Unlimited resources'], 0],
            ['What divides memory into fixed-size blocks called pages?', ['Paging', 'Segmentation', 'Swapping', 'Caching'], 0],
        ],
        'COM223' => [
            ['What does SQL stand for?', ['Structured Query Language', 'Simple Query Logic', 'Sequential Query Language', 'Standard Question Language'], 0],
            ['A relational database stores data in tables.', true],
            ['Which SQL command adds new rows to a table?', ['INSERT', 'SELECT', 'ALTER', 'GRANT'], 0],
            ['Which key uniquely identifies each row of a table?', ['Primary key', 'Foreign key', 'Candidate index', 'Composite field'], 0],
            ['The DELETE command removes a whole table and its structure.', false],
            ['Which clause filters rows in a SELECT statement?', ['WHERE', 'ORDER BY', 'GROUP BY', 'FROM'], 0],
            ['Which normal form removes repeating groups?', ['First normal form', 'Second normal form', 'Third normal form', 'Boyce-Codd normal form'], 0],
            ['What does a JOIN do?', ['Combines rows from two or more tables', 'Deletes duplicates', 'Creates a backup', 'Encrypts a table'], 0],
            ['Which property of a transaction means it happens completely or not at all?', ['Atomicity', 'Consistency', 'Isolation', 'Durability'], 0],
            ['Which SQL function counts the rows in a result?', ['COUNT()', 'SUM()', 'MAX()', 'LEN()'], 0],
        ],
        'STA221' => [
            ['What is the mean of 5, 10 and 15?', ['10', '15', '30', '5'], 0],
            ['The standard deviation can never be negative.', true],
            ['Which measure is most affected by extreme values?', ['Mean', 'Median', 'Mode', 'Quartile'], 0],
            ['What is the probability of an impossible event?', ['0', '1', '0.5', '-1'], 0],
            ['Correlation always proves causation.', false],
            ['Which sampling method gives every member an equal chance of selection?', ['Simple random sampling', 'Quota sampling', 'Convenience sampling', 'Judgement sampling'], 0],
            ['What is the variance if the standard deviation is 3?', ['9', '3', '6', '1.5'], 0],
            ['Which distribution is bell-shaped and symmetric?', ['Normal distribution', 'Poisson distribution', 'Uniform distribution', 'Exponential distribution'], 0],
            ['What does a correlation coefficient of -1 show?', ['A perfect negative relationship', 'No relationship', 'A weak positive relationship', 'A perfect positive relationship'], 0],
            ['What is the middle value of an ordered data set called?', ['Median', 'Mean', 'Mode', 'Range'], 0],
        ],
        'GNS202' => [
            ['Which of these is a feature of a good report?', ['Clarity', 'Vagueness', 'Repetition', 'Slang'], 0],
            ['A summary should be shorter than the original text.', true],
            ['Which part of a report states what was found?', ['Findings', 'Title page', 'Appendix', 'Bibliography'], 0],
            ['What is a formal presentation of ideas to an audience called?', ['A speech', 'A memo', 'A note', 'A chat'], 0],
            ['Plagiarism is acceptable if the source is popular.', false],
            ['Which reference list style is commonly used in the social sciences?', ['APA', 'HTML', 'ISBN', 'PDF'], 0],
            ['What is the main aim of persuasive writing?', ['To convince the reader', 'To list facts only', 'To entertain only', 'To describe a place'], 0],
            ['Which word best completes: "The results ___ been analysed."', ['have', 'has', 'is', 'was'], 0],
            ['What is a short statement of a report\'s key points at its start called?', ['Executive summary', 'Appendix', 'Index', 'Glossary'], 0],
            ['Which of these improves listening?', ['Paying attention to the speaker', 'Interrupting often', 'Looking at your phone', 'Planning your reply only'], 0],
        ],
        'COM224' => [
            ['Which language is officially supported for Android development?', ['Kotlin', 'COBOL', 'Fortran', 'Pascal'], 0],
            ['iOS apps can be written in Swift.', true],
            ['What is an APK?', ['An Android app package', 'An iPhone accessory', 'A web browser', 'A database'], 0],
            ['Which part of an app is what the user sees and touches?', ['User interface', 'Server', 'Compiler', 'Database engine'], 0],
            ['Mobile apps can never work offline.', false],
            ['Which tool is the official IDE for Android?', ['Android Studio', 'Xcode', 'Excel', 'Paint'], 0],
            ['What lets an app run on both Android and iOS from one code base?', ['A cross-platform framework', 'A device driver', 'A spreadsheet', 'A firewall'], 0],
            ['Which permission does an app need to use the camera?', ['Camera permission', 'Storage permission only', 'No permission', 'Network permission only'], 0],
            ['Where are most Android apps published?', ['Google Play Store', 'Windows Update', 'BIOS', 'Command prompt'], 0],
            ['What is an emulator used for in mobile development?', ['Running and testing apps on a computer', 'Charging phones', 'Printing code', 'Designing logos'], 0],
        ],
        'COM225' => [
            ['What is the smallest element of a raster image?', ['Pixel', 'Vector', 'Polygon', 'Frame'], 0],
            ['RGB stands for red, green and blue.', true],
            ['Which transformation changes the size of an object?', ['Scaling', 'Translation', 'Rotation', 'Reflection'], 0],
            ['Which transformation moves an object without changing its shape?', ['Translation', 'Scaling', 'Shearing', 'Clipping'], 0],
            ['Vector graphics lose quality when enlarged.', false],
            ['What is removing parts of a picture outside a window called?', ['Clipping', 'Shading', 'Rendering', 'Scaling'], 0],
            ['Which algorithm is classically used to draw straight lines on a raster display?', ['Bresenham\'s algorithm', 'Dijkstra\'s algorithm', 'Bubble sort', 'Binary search'], 0],
            ['What is the process of generating an image from a model called?', ['Rendering', 'Compiling', 'Linking', 'Parsing'], 0],
            ['How many values does an RGB colour need?', ['3', '1', '2', '4'], 0],
            ['Which device mainly displays computer graphics?', ['Monitor', 'Keyboard', 'Mouse', 'Scanner'], 0],
        ],
        'COM311' => [
            ['What is the discipline of building software systematically called?', ['Software engineering', 'Data entry', 'Hardware repair', 'Graphic design'], 0],
            ['Testing can show that bugs exist but cannot prove there are none.', true],
            ['Which testing checks individual units of code?', ['Unit testing', 'Acceptance testing', 'System testing', 'Beta testing'], 0],
            ['Which model delivers working software in short iterations?', ['Agile', 'Waterfall', 'V-model', 'Big bang'], 0],
            ['Documentation is not part of software engineering.', false],
            ['What does UML stand for?', ['Unified Modeling Language', 'Universal Machine Language', 'User Modeling Logic', 'Unified Markup Language'], 0],
            ['Which UML diagram shows how users interact with a system?', ['Use case diagram', 'Class diagram', 'Deployment diagram', 'Package diagram'], 0],
            ['What is changing code to improve its structure without changing its behaviour called?', ['Refactoring', 'Debugging', 'Deploying', 'Compiling'], 0],
            ['Which testing is done by end users to accept the system?', ['Acceptance testing', 'Unit testing', 'Integration testing', 'Regression testing'], 0],
            ['Which tool tracks changes to source code over time?', ['Version control', 'Spreadsheet', 'Compiler', 'Antivirus'], 0],
        ],
        'COM312' => [
            ['Which of these is malicious software?', ['Virus', 'Compiler', 'Browser', 'Editor'], 0],
            ['A strong password mixes letters, numbers and symbols.', true],
            ['What does a firewall do?', ['Filters network traffic', 'Speeds up the CPU', 'Stores backups', 'Prints documents'], 0],
            ['What is tricking people into revealing passwords by fake messages called?', ['Phishing', 'Spooling', 'Paging', 'Caching'], 0],
            ['Encryption makes data readable to everyone.', false],
            ['What does the "C" in the CIA triad stand for?', ['Confidentiality', 'Control', 'Compliance', 'Cryptography'], 0],
            ['Which method proves who a user is?', ['Authentication', 'Authorization', 'Auditing', 'Archiving'], 0],
            ['Which attack floods a server with traffic to make it unavailable?', ['Denial of service', 'Phishing', 'Spoofing', 'Keylogging'], 0],
            ['What is using two different proofs of identity to log in called?', ['Two-factor authentication', 'Single sign-on', 'Password reuse', 'Encryption'], 0],
            ['Which software detects and removes malware?', ['Antivirus', 'Compiler', 'Word processor', 'Media player'], 0],
        ],
        'COM313' => [
            ['Which language runs in the web browser to make pages interactive?', ['JavaScript', 'COBOL', 'Assembly', 'Fortran'], 0],
            ['PHP is a server-side scripting language.', true],
            ['Which HTTP method is usually used to submit a form that changes data?', ['POST', 'GET', 'HEAD', 'TRACE'], 0],
            ['What does a web server do?', ['Serves web pages to clients', 'Compiles C programs', 'Edits photos', 'Manages printers'], 0],
            ['Cookies are stored on the web server only.', false],
            ['Which format is commonly used to exchange data between a browser and a server?', ['JSON', 'BMP', 'MP3', 'EXE'], 0],
            ['What does an HTTP status code of 404 mean?', ['Not found', 'Success', 'Server error', 'Redirect'], 0],
            ['Which attack injects malicious SQL through user input?', ['SQL injection', 'Phishing', 'Spoofing', 'Spamming'], 0],
            ['What keeps a user signed in across pages on the server?', ['A session', 'A compiler', 'A firewall', 'A router'], 0],
            ['Which tag links an external JavaScript file to a page?', ['<script>', '<link>', '<js>', '<style>'], 0],
        ],
        'MTH311' => [
            ['Which technique finds the best value of a linear objective under constraints?', ['Linear programming', 'Interpolation', 'Differentiation', 'Sorting'], 0],
            ['Operations research helps make decisions.', true],
            ['What is the region of all points that satisfy every constraint called?', ['Feasible region', 'Infeasible region', 'Range', 'Domain'], 0],
            ['Which method solves linear programming problems by moving between corner points?', ['Simplex method', 'Bisection method', 'Euler method', 'Newton method'], 0],
            ['In a transportation problem, total supply must always exceed total demand.', false],
            ['Which technique finds the longest path of dependent tasks in a project?', ['Critical path method', 'Bubble sort', 'Binary search', 'Regression'], 0],
            ['What models customers waiting for service?', ['Queueing theory', 'Graph colouring', 'Set theory', 'Matrix inversion'], 0],
            ['In linear programming, what is the function to maximize or minimize called?', ['Objective function', 'Constraint', 'Slack variable', 'Basis'], 0],
            ['Which problem assigns n jobs to n workers at least cost?', ['Assignment problem', 'Knapsack problem', 'Travelling salesman problem', 'Queueing problem'], 0],
            ['What is added to a less-than-or-equal constraint to make it an equation?', ['A slack variable', 'A surplus variable', 'An artificial variable', 'A constant'], 0],
        ],
        'GNS301' => [
            ['What is a person who starts and runs a business called?', ['Entrepreneur', 'Employee', 'Customer', 'Regulator'], 0],
            ['A business plan describes how a business will make money.', true],
            ['Which of these is a source of start-up finance?', ['Personal savings', 'Income tax', 'Overtime', 'Inflation'], 0],
            ['What is the money left after all costs are paid called?', ['Profit', 'Revenue', 'Capital', 'Turnover'], 0],
            ['Entrepreneurs never take risks.', false],
            ['What is identifying who will buy a product called?', ['Market research', 'Bookkeeping', 'Auditing', 'Taxation'], 0],
            ['Which analysis looks at strengths, weaknesses, opportunities and threats?', ['SWOT analysis', 'PEST analysis only', 'Ratio analysis', 'Cost analysis'], 0],
            ['What is a business owned by one person called?', ['Sole proprietorship', 'Partnership', 'Public company', 'Cooperative'], 0],
            ['What is the point where revenue equals costs called?', ['Break-even point', 'Profit margin', 'Turnover', 'Dividend'], 0],
            ['Which of these is a fixed cost?', ['Rent', 'Raw materials per unit', 'Sales commission', 'Packaging per item'], 0],
        ],
        'COM314' => [
            ['What does AI stand for?', ['Artificial Intelligence', 'Automated Input', 'Advanced Interface', 'Applied Information'], 0],
            ['Machine learning is a branch of artificial intelligence.', true],
            ['Which test checks whether a machine can imitate a human in conversation?', ['Turing test', 'Unit test', 'Stress test', 'Blind test'], 0],
            ['Learning from labelled examples is called what?', ['Supervised learning', 'Unsupervised learning', 'Reinforcement learning', 'Rote learning'], 0],
            ['An expert system has no knowledge base.', false],
            ['Which search algorithm explores level by level?', ['Breadth-first search', 'Depth-first search', 'Hill climbing', 'Binary search'], 0],
            ['Which learning style rewards an agent for good actions?', ['Reinforcement learning', 'Supervised learning', 'Clustering', 'Regression'], 0],
            ['What is grouping similar data without labels called?', ['Clustering', 'Classification', 'Sorting', 'Indexing'], 0],
            ['Which field lets computers understand human language?', ['Natural language processing', 'Computer graphics', 'Networking', 'Compilers'], 0],
            ['What is a network of connected nodes inspired by the brain called?', ['Neural network', 'Local area network', 'Bus network', 'Mesh network'], 0],
        ],
        'COM315' => [
            ['What is delivering computing services over the internet called?', ['Cloud computing', 'Batch processing', 'Spooling', 'Embedded computing'], 0],
            ['Cloud services are often paid for by usage.', true],
            ['Which service model provides virtual machines and storage?', ['IaaS', 'SaaS', 'PaaS', 'DaaS'], 0],
            ['Webmail like Gmail is an example of which model?', ['SaaS', 'IaaS', 'PaaS', 'HaaS'], 0],
            ['A private cloud is shared by the general public.', false],
            ['Which model gives developers a platform to build and run apps?', ['PaaS', 'SaaS', 'IaaS', 'NaaS'], 0],
            ['What is adding resources automatically as demand grows called?', ['Scalability', 'Latency', 'Redundancy', 'Fragmentation'], 0],
            ['What runs several virtual machines on one physical server?', ['A hypervisor', 'A compiler', 'A router', 'A browser'], 0],
            ['Which cloud mixes private and public clouds?', ['Hybrid cloud', 'Community cloud', 'Public cloud', 'Personal cloud'], 0],
            ['What is a main risk of storing data in the cloud?', ['Data security and privacy', 'Too much paper', 'Slower typing', 'Monitor glare'], 0],
        ],
        'COM321' => [
            ['What is planning, organising and controlling a software project called?', ['Project management', 'Debugging', 'Compiling', 'Networking'], 0],
            ['A project has a defined start and end.', true],
            ['Which chart shows tasks against time?', ['Gantt chart', 'Pie chart', 'Scatter plot', 'Histogram'], 0],
            ['What are the three classic project constraints?', ['Scope, time and cost', 'Code, tests and bugs', 'Input, process and output', 'Users, servers and data'], 0],
            ['Risk management is only needed after a project fails.', false],
            ['What is a significant event or point in a project called?', ['Milestone', 'Sprint', 'Backlog', 'Patch'], 0],
            ['Which technique estimates effort from the size of the software?', ['COCOMO', 'SWOT', 'PERT only', 'UML'], 0],
            ['In Scrum, what is a short fixed period of work called?', ['Sprint', 'Phase', 'Release', 'Cycle time'], 0],
            ['Which document lists all the work a project includes?', ['Work breakdown structure', 'Invoice', 'Test log', 'User manual'], 0],
            ['Who is mainly responsible for delivering a project?', ['Project manager', 'End user', 'Customer care', 'Auditor'], 0],
        ],
        'COM322' => [
            ['What translates a high-level program into machine code?', ['Compiler', 'Editor', 'Linker only', 'Debugger'], 0],
            ['Lexical analysis is the first phase of compilation.', true],
            ['What does the lexical analyser produce?', ['Tokens', 'Machine code', 'Parse trees only', 'Object files'], 0],
            ['Which phase checks the grammar of the program?', ['Syntax analysis', 'Lexical analysis', 'Code generation', 'Optimization'], 0],
            ['An interpreter produces a complete executable file before running.', false],
            ['What structure stores identifiers and their attributes?', ['Symbol table', 'Stack frame', 'Heap', 'Queue'], 0],
            ['Which grammar type is used for most programming language syntax?', ['Context-free grammar', 'Regular grammar only', 'Unrestricted grammar', 'Natural grammar'], 0],
            ['Which phase improves code to run faster or use less memory?', ['Code optimization', 'Lexical analysis', 'Parsing', 'Linking'], 0],
            ['Which tool generates a lexical analyser from patterns?', ['Lex', 'Yacc', 'Make', 'Git'], 0],
            ['What is a parse tree?', ['A tree showing how a program fits the grammar', 'A list of tokens', 'A memory map', 'A file directory'], 0],
        ],
        'COM323' => [
            ['Which architecture stores programs and data in the same memory?', ['Von Neumann', 'Harvard', 'RISC only', 'Dataflow'], 0],
            ['Cache memory is faster than main memory.', true],
            ['Which register holds the address of the next instruction?', ['Program counter', 'Accumulator', 'Status register', 'Index register'], 0],
            ['What does RISC stand for?', ['Reduced Instruction Set Computer', 'Rapid Instruction System Computer', 'Real Integer Set Computer', 'Reduced Integrated System Circuit'], 0],
            ['A 32-bit processor can only run 32 instructions.', false],
            ['What is overlapping the stages of several instructions called?', ['Pipelining', 'Paging', 'Polling', 'Spooling'], 0],
            ['Which cycle does the CPU repeat to run a program?', ['Fetch-decode-execute', 'Input-output', 'Save-load', 'Boot-shutdown'], 0],
            ['Which bus carries data between the CPU and memory?', ['Data bus', 'Address bus', 'Control bus', 'Power bus'], 0],
            ['What signals the CPU to stop and handle an event?', ['Interrupt', 'Register', 'Opcode', 'Cache miss'], 0],
            ['What is the part of an instruction that says what operation to perform?', ['Opcode', 'Operand', 'Address', 'Flag'], 0],
        ],
        'STA321' => [
            ['What is checking that products meet a required standard called?', ['Quality control', 'Marketing', 'Bookkeeping', 'Recruitment'], 0],
            ['A control chart tracks a process over time.', true],
            ['Which chart plots the means of samples?', ['X-bar chart', 'Pie chart', 'Bar chart', 'Pictogram'], 0],
            ['What are the lines above and below the centre of a control chart called?', ['Control limits', 'Axes', 'Gridlines', 'Trend lines'], 0],
            ['A process inside its control limits must be perfect.', false],
            ['What is checking a sample of a batch to accept or reject it called?', ['Acceptance sampling', 'Census', 'Random walk', 'Regression'], 0],
            ['Which chart shows the number of defective items in samples?', ['np chart', 'X-bar chart', 'R chart', 'Line graph'], 0],
            ['Variation from identifiable, fixable causes is called what?', ['Assignable cause variation', 'Common cause variation', 'Random noise only', 'Sampling error'], 0],
            ['Which chart ranks problems by how often they occur?', ['Pareto chart', 'Pie chart', 'Scatter plot', 'Run chart'], 0],
            ['Six Sigma aims to reduce what?', ['Defects', 'Sales', 'Staff', 'Prices'], 0],
        ],
        'GNS302' => [
            ['What is a systematic investigation to answer a question called?', ['Research', 'Guessing', 'Advertising', 'Gossip'], 0],
            ['A hypothesis is a testable statement.', true],
            ['Which part of a project reviews what others have written on the topic?', ['Literature review', 'Abstract', 'Appendix', 'Acknowledgement'], 0],
            ['Which data is collected first-hand by the researcher?', ['Primary data', 'Secondary data', 'Archived data', 'Published data'], 0],
            ['Copying someone\'s work without credit is acceptable in research.', false],
            ['Which section explains how the research was carried out?', ['Methodology', 'Introduction', 'Conclusion', 'References'], 0],
            ['What is a short summary at the start of a research report called?', ['Abstract', 'Appendix', 'Index', 'Preface'], 0],
            ['Which instrument collects responses with written questions?', ['Questionnaire', 'Thermometer', 'Compass', 'Barometer'], 0],
            ['What is the group a researcher wants to draw conclusions about called?', ['Population', 'Sample frame', 'Variable', 'Hypothesis'], 0],
            ['Which section lists all the sources cited?', ['References', 'Abstract', 'Methodology', 'Results'], 0],
        ],
        'COM324' => [
            ['What is buying and selling goods over the internet called?', ['E-commerce', 'E-learning', 'E-mail', 'E-voting'], 0],
            ['Online stores can sell to customers in other countries.', true],
            ['Which model describes a business selling directly to consumers?', ['B2C', 'B2B', 'C2C', 'G2G'], 0],
            ['Which model describes consumers selling to other consumers?', ['C2C', 'B2C', 'B2B', 'B2G'], 0],
            ['E-commerce payments never need security.', false],
            ['What protects card details sent to an online shop?', ['Encryption (HTTPS)', 'Large fonts', 'Bright colours', 'Pop-up ads'], 0],
            ['What is an online list of a shop\'s products called?', ['Catalogue', 'Ledger', 'Invoice', 'Receipt'], 0],
            ['What holds the items a customer intends to buy on a shopping site?', ['Shopping cart', 'Wish list only', 'Search bar', 'Footer'], 0],
            ['Which service processes card payments for online shops?', ['A payment gateway', 'A compiler', 'A search engine', 'A spreadsheet'], 0],
            ['What is the delivery of goods to the customer called?', ['Fulfilment', 'Prospecting', 'Auditing', 'Indexing'], 0],
        ],
        'COM325' => [
            ['Who manages and maintains an organisation\'s network?', ['Network administrator', 'Graphic designer', 'Accountant', 'Receptionist'], 0],
            ['User accounts should have only the access they need.', true],
            ['Which command tests whether a host can be reached?', ['ping', 'copy', 'format', 'dir'], 0],
            ['Which protocol lets an administrator log in securely to a remote machine?', ['SSH', 'Telnet', 'FTP', 'HTTP'], 0],
            ['Backups are only needed after data is lost.', false],
            ['What groups network devices logically regardless of physical location?', ['VLAN', 'WAN', 'MAN', 'PAN'], 0],
            ['Which service centrally manages users and computers in a Windows network?', ['Active Directory', 'Notepad', 'Paint', 'Calculator'], 0],
            ['Which protocol is used to monitor network devices?', ['SNMP', 'SMTP', 'POP3', 'IMAP'], 0],
            ['What records events on a server for later review?', ['Logs', 'Fonts', 'Themes', 'Wallpapers'], 0],
            ['Which device provides power during an electricity cut?', ['UPS', 'Router', 'Switch', 'Modem'], 0],
        ],
    ];

    /**
     * Each student's ability (their usual exam mark before the course and
     * a per-course variation), by student id.
     *
     * @var array<int, float>
     */
    protected array $abilities = [];

    /**
     * @return array<string, array<string, array<string, Course>>> by level, semester and course code
     */
    protected function createCourses(School $school, Department $department): array
    {
        $courses = [];

        foreach (self::COURSES as $levelCode => $semesters) {
            foreach ($semesters as $semester => $list) {
                foreach ($list as $code => [$title, $units, $isElective]) {
                    $courses[$levelCode][$semester][$code] = Course::create([
                        'school_id' => $school->id,
                        'department_id' => $department->id,
                        'level_code' => $levelCode,
                        'semester' => $semester,
                        'code' => $code,
                        'title' => $title,
                        'credit_units' => $units,
                        'is_elective' => $isElective,
                        'is_cbt' => true,
                    ]);
                }
            }
        }

        return $courses;
    }

    /**
     * The course's exam as a CBT out of 100: written and published by the
     * Exam Officer, taken by every student registered for the course that
     * semester (carryover students included), closed (which records the
     * marks and finalizes the assessment), then dated back to when it opened.
     */
    protected function runExam(Course $course, AcademicSession $session, User $examOfficer, CarbonImmutable $opens): void
    {
        $cbt = CbtTest::create([
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'created_by' => $examOfficer->id,
            'title' => ucfirst((string) $course->semester).' Semester Examination - '.$course->title,
            'type' => CbtTest::TYPE_EXAM,
            'duration_minutes' => 60,
            'max_score' => 100,
            'status' => CbtTest::DRAFT,
        ]);

        foreach (self::BANK[$course->code] as $order => $item) {
            $isTrueFalse = count($item) === 2;
            $question = CbtQuestion::create([
                'cbt_test_id' => $cbt->id,
                'question_text' => $item[0],
                'type' => $isTrueFalse ? 'true_false' : 'mcq',
                'marks' => self::QUESTION_MARKS[$order],
                'order' => $order,
            ]);

            $options = $isTrueFalse
                ? [['True', $item[1] === true], ['False', $item[1] === false]]
                : collect($item[1])->map(fn (string $text, int $index): array => [$text, $index === $item[2]])->all();

            foreach ($options as $position => [$text, $correct]) {
                CbtOption::create(['cbt_question_id' => $question->id, 'option_text' => $text, 'is_correct' => $correct, 'order' => $position]);
            }
        }

        $cbt->fresh()->publish($examOfficer);

        $questions = $cbt->questions()->with('options')->orderBy('order')->get()->all();
        $sitters = Student::query()
            ->whereHas('courseRegistrations', fn ($query) => $query->where('course_id', $course->id)->where('academic_session_id', $session->id)->where('status', 'approved'))
            ->orderBy('matric_number')
            ->get();

        foreach ($sitters as $student) {
            $this->sitExam($cbt, $student, $questions, $this->score($student, $course));
        }

        $cbt->fresh()->close($examOfficer);
        $this->dateInThePast($cbt, $opens);
    }

    /**
     * The student's exam score, a multiple of 5 from 10 to 100: their
     * ability, the course's difficulty, and a fixed per-student-and-course
     * variation of up to 10 marks either way, so every grade turns up.
     */
    protected function score(Student $student, Course $course): int
    {
        $difficulty = self::COURSES[$course->level_code][$course->semester][$course->code][3];
        $variation = crc32($student->matric_number.$course->code) % 21 - 10;

        return (int) max(10, min(100, round(($this->abilities[$student->id] + $difficulty + $variation) / 5) * 5));
    }

    /**
     * One attempt through the real start / save / submit actions, answering
     * every question: right for a set of questions whose marks add up to the
     * score, wrong for the rest.
     *
     * @param  array<int, CbtQuestion>  $questions  in question order
     */
    protected function sitExam(CbtTest $cbt, Student $student, array $questions, int $score): CbtAttempt
    {
        $attempt = app(StartCbtAttempt::class)->handle($student, $cbt, '127.0.0.1', 'Seeder');
        $token = app(ManageAttemptSession::class)->open($attempt);
        $right = $this->questionsAddingUpTo($score, crc32($student->matric_number.$cbt->id));

        $answers = array_map(fn (CbtQuestion $question, int $index): array => [
            'question_id' => $question->id,
            'option_id' => ($question->options->firstWhere('is_correct', in_array($index, $right, true)) ?? $question->options->first())->id,
            'revision' => 1,
            'flagged' => false,
        ], $questions, array_keys($questions));

        app(SaveCbtAnswers::class)->handle($attempt, $token, $answers);
        app(SubmitCbtAttempt::class)->handle($attempt->fresh(), $token, collect($answers)->pluck('revision', 'question_id')->all());

        return $attempt->fresh();
    }

    /**
     * Positions of questions whose marks add up to the score; which of the
     * possible sets is used depends on the seed, so students with the same
     * score don't all get the same questions right.
     *
     * @return array<int, int>
     */
    protected function questionsAddingUpTo(int $score, int $seed): array
    {
        $sets = [];

        for ($mask = 0; $mask < 2 ** count(self::QUESTION_MARKS); $mask++) {
            $positions = array_values(array_filter(array_keys(self::QUESTION_MARKS), fn (int $position): bool => (bool) ($mask & (1 << $position))));

            if (array_sum(array_map(fn (int $position): int => self::QUESTION_MARKS[$position], $positions)) === $score) {
                $sets[] = $positions;
            }
        }

        return $sets[$seed % count($sets)];
    }

    /**
     * Dates the exam and its attempts back to when it opened.
     */
    protected function dateInThePast(CbtTest $cbt, CarbonImmutable $opens): void
    {
        $cbt->update(['starts_at' => $opens, 'ends_at' => $opens->addHours(2)]);

        $cbt->attempts()->orderBy('id')->get()->each(function (CbtAttempt $attempt, int $index) use ($cbt, $opens): void {
            $started = $opens->addMinutes(2 + intdiv($index, 10));

            DB::table('cbt_attempts')->where('id', $attempt->id)->update([
                'started_at' => $started,
                'expires_at' => $started->addMinutes($cbt->duration_minutes),
                'submitted_at' => $started->addMinutes(35 + $index % 20),
            ]);
        });
    }
}
