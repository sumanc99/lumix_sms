<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>CBT access codes - {{ $courseCode }} - {{ $cbtTitle }}</title>
    <style>
@include('pdf.partials.course-sheet-styles')
        .code { width: 110px; text-align: center; font-size: 13px; font-weight: bold; letter-spacing: 1px; }
        .note { margin: 8px 0 0; font-size: 9.5px; color: #444; }
        .warning { margin: 0 0 10px; font-size: 9.5px; color: #a33; text-align: center; }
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

    <p class="title">CBT Access Codes</p>
    <p class="warning">Confidential - for the Exam Officer's use in the examination hall only. Do not post or circulate this sheet.</p>

    <table class="info">
        <tr>
            <th>CBT</th><td>{{ $cbtTitle }} ({{ $type }})</td>
        </tr>
        <tr>
            <th>Course</th><td>{{ $courseCode }} — {{ $courseTitle }}</td>
        </tr>
        <tr>
            <th>Session</th><td>{{ $session }}</td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th class="matric">Matric Number</th>
                <th>Student Name</th>
                <th class="code">Access Code</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="matric">{{ $row['matric'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td class="code">{{ $row['code'] }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty">No new codes were generated - every eligible student already has an active or used code.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="note">
        {{ count($rows) }} of {{ $eligible }} eligible student(s) received a new code (a student already mid-attempt is skipped).
        Each code works once, only for the student it was issued to, and is deleted once this CBT closes.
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
