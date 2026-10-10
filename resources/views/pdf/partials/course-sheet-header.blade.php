<div class="header">
    @if ($logo)
        <img src="{{ $logo }}" alt="">
    @endif
    <p class="school-name">{{ $schoolName }}</p>
</div>

<hr class="rule">

<p class="title">{{ $sheetTitle }}</p>

<table class="info">
    <tr>
        <th>Faculty</th><td>{{ $faculty }}</td>
        <th>Department</th><td>{{ $department }}</td>
    </tr>
    <tr>
        <th>Course Code</th><td>{{ $courseCode }}</td>
        <th>Course Title</th><td>{{ $courseTitle }}</td>
    </tr>
    <tr>
        <th>Prepared By</th><td>{{ $preparedByName }}</td>
        <th>Session</th><td>{{ $session }}</td>
    </tr>
    <tr>
        <th>Semester</th><td>{{ $semester }}</td>
        <th>Level</th><td>{{ $level }}</td>
    </tr>
</table>
