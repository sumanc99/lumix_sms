<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>CBT score sheet - {{ $courseCode }} - {{ $cbtTitle }}</title>
    <style>
@include('pdf.partials.course-sheet-styles')
        .score { width: 62px; text-align: center; }
        .center { text-align: center; }
        .small { font-size: 9.5px; }
        .note { margin: 8px 0 0; font-size: 9.5px; color: #444; }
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

    <p class="title">CBT Score Sheet</p>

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
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th class="sn">S/N</th>
                <th class="matric">Matric Number</th>
                <th>Student Name</th>
                <th>Course</th>
                <th>Level</th>
                <th>CBT</th>
                <th class="center">Type</th>
                <th class="score">Score Obtained</th>
                <th class="score">Maximum Score</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="sn">{{ $row['sn'] }}</td>
                    <td class="matric">{{ $row['matric'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['course'] }}</td>
                    <td>{{ $row['level'] }}</td>
                    <td>{{ $row['cbt'] }}</td>
                    <td class="center">{{ $row['type'] }}</td>
                    <td class="score"><strong>{{ rtrim(rtrim(number_format($row['score'], 2, '.', ''), '0'), '.') }}</strong></td>
                    <td class="score">{{ rtrim(rtrim(number_format($row['max'], 2, '.', ''), '0'), '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty">No student has a recorded result for this CBT.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="note">
        {{ count($rows) }} of {{ $registered }} registered {{ \Illuminate\Support\Str::plural('student', $registered) }} took this CBT.
        @if ($withoutResult > 0) {{ $withoutResult }} finalized {{ \Illuminate\Support\Str::plural('attempt', $withoutResult) }} without an official result (student not registered) {{ $withoutResult === 1 ? 'is' : 'are' }} not listed. @endif
        @if ($reopened > 0) This CBT was reopened {{ $reopened }} {{ $reopened === 1 ? 'time' : 'times' }}. @endif
        Scores are the official results recorded from finalized attempts.
    </p>

    <div class="footer">
        <table>
            <tr>
                <td>{{ $schoolName }} &middot; {{ $courseCode }} &middot; {{ $cbtTitle }}</td>
                <td class="right">Generated {{ $generatedOn }} by {{ $generatedBy }} &middot; Page <span class="page"></span></td>
            </tr>
        </table>
    </div>
</body>
</html>
