<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>CBT exam report - {{ $courseCode }} - {{ $cbtTitle }}</title>
    <style>
@include('pdf.partials.course-sheet-styles')
        .center { text-align: center; }
        .small { font-size: 9.5px; }
        .note { margin: 8px 0 0; font-size: 9.5px; color: #444; }
        .section-title { margin: 14px 0 6px; font-size: 12px; font-weight: bold; text-transform: uppercase; }
        .correct-row td { background: #eef7ee; }
        .student-block { page-break-inside: avoid; margin-bottom: 14px; }
        .student-heading { font-size: 11px; font-weight: bold; margin: 0 0 4px; }
        .student-meta { font-size: 9.5px; color: #444; margin: 0 0 6px; }
        .ans { width: 46px; text-align: center; }
        .q-no { width: 32px; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        @if ($logo)
            <img src="{{ $logo }}" alt="">
        @endif
        <p class="school-name">{{ $schoolName }}</p>
    </div>

    <hr class="rule">

    <p class="title">CBT Exam Report</p>

    <table class="info">
        <tr>
            <th>CBT</th><td>{{ $cbtTitle }}</td>
            <th>Type</th><td>{{ $type }}</td>
        </tr>
        <tr>
            <th>Course</th><td>{{ $courseCode }} — {{ $courseTitle }}</td>
            <th>Level</th><td>{{ $level }}</td>
        </tr>
        <tr>
            <th>Session</th><td>{{ $session }}</td>
            <th>Semester</th><td>{{ $semester }}</td>
        </tr>
        <tr>
            <th>Closed on</th><td>{{ $closedAt }}</td>
            <th>Counts out of</th><td>{{ rtrim(rtrim(number_format($maxScore, 2, '.', ''), '0'), '.') }}</td>
        </tr>
    </table>

    <p class="section-title">Questions</p>
    <table class="grid">
        <thead>
            <tr>
                <th class="q-no">#</th>
                <th>Question</th>
                <th class="center">Type</th>
                <th class="mark">Marks</th>
                <th>Options (correct answer shaded)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($questions as $question)
                <tr>
                    <td class="q-no">{{ $question['number'] }}</td>
                    <td>{{ $question['text'] }}</td>
                    <td class="center">{{ $question['type'] }}</td>
                    <td class="mark">{{ $question['marks'] }}</td>
                    <td>
                        @foreach ($question['options'] as $option)
                            <span @if ($option['correct']) style="background:#dff0d8; padding:1px 4px; border-radius:2px;" @endif>
                                {{ $option['letter'] }}. {{ $option['text'] }}
                            </span>@if (! $loop->last) &nbsp;&middot;&nbsp; @endif
                        @endforeach
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="section-title">Student submissions</p>

    @forelse ($students as $student)
        <div class="student-block">
            <p class="student-heading">{{ $student['matric'] }} — {{ $student['name'] }}</p>
            <p class="student-meta">
                Score: {{ rtrim(rtrim(number_format($student['score'], 2, '.', ''), '0'), '.') }} / {{ rtrim(rtrim(number_format($maxScore, 2, '.', ''), '0'), '.') }}
                ({{ $student['percent'] }}%)
                &middot; Submitted: {{ $student['submittedAt']?->format('j M Y, H:i') ?? '—' }}
                &middot; Ended by: {{ match ($student['finalizedReason']) { 'student' => 'Student', 'time_expired' => 'Time ran out', 'violation' => 'Left the page too often', 'cbt_closed' => 'CBT closed', default => $student['finalizedReason'] ?? '—' } }}
                @if ($student['attemptNumber'] > 1) &middot; <strong>Retake (attempt {{ $student['attemptNumber'] }})</strong> @endif
                @if ($student['violationCount'] > 0) &middot; Left page {{ $student['violationCount'] }} {{ \Illuminate\Support\Str::plural('time', $student['violationCount']) }} @endif
            </p>
            <table class="grid small">
                <thead>
                    <tr>
                        <th class="q-no">#</th>
                        <th class="ans">Answer</th>
                        <th class="center">Correct</th>
                        <th class="mark">Marks</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($student['answers'] as $answer)
                        <tr @if ($answer['correct']) class="correct-row" @endif>
                            <td class="q-no">{{ $answer['number'] }}</td>
                            <td class="ans">{{ $answer['selected'] ?? 'No answer' }}</td>
                            <td class="center">{{ $answer['correct'] ? 'Yes' : 'No' }}</td>
                            <td class="mark">{{ rtrim(rtrim(number_format($answer['marksAwarded'], 2, '.', ''), '0'), '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <p class="note">No student took this CBT.</p>
    @endforelse

    <p class="note">
        {{ $attempted }} of {{ $registered }} registered {{ \Illuminate\Support\Str::plural('student', $registered) }} attempted this CBT.
        @if ($withoutResult > 0) {{ $withoutResult }} finalized {{ \Illuminate\Support\Str::plural('attempt', $withoutResult) }} without an official result (student not registered) {{ $withoutResult === 1 ? 'is' : 'are' }} not reflected in the permanent score sheet. @endif
        @if ($reopened > 0) This CBT was reopened {{ $reopened }} {{ $reopened === 1 ? 'time' : 'times' }} before this closure. @endif
        This report is the permanent record of the examination's questions and every student's answers; the operational data it was built from is deleted once this report is saved.
    </p>

    <div class="footer">
        <table>
            <tr>
                <td>{{ $schoolName }} &middot; {{ $courseCode }} &middot; {{ $cbtTitle }}</td>
                <td class="right">Generated {{ $generatedOn }} &middot; Page <span class="page"></span></td>
            </tr>
        </table>
    </div>
</body>
</html>
