<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>CA sheet - {{ $courseCode }} - {{ $session }}</title>
    <style>
@include('pdf.partials.course-sheet-styles')
        .score { width: 58px; text-align: center; }
    </style>
</head>
<body>
    @php($sheetTitle = 'Continuous Assessment (CA) Sheet')
    @include('pdf.partials.course-sheet-header')

    <table class="grid">
        <thead>
            <tr>
                <th class="sn">S/N</th>
                <th>Student Name</th>
                <th class="matric">Matric Number</th>
                @if ($showDepartment)
                    <th>Department</th>
                @endif
                @foreach (range(1, $assessments) as $n)
                    <th class="score">CA {{ $n }} @if ($maxScore)<br>(/{{ $maxScore }})@endif</th>
                @endforeach
                <th class="score">Total CA @if ($maxScore)<br>(/{{ $maxScore * $assessments }})@endif</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($students as $student)
                <tr>
                    <td class="sn">{{ $loop->iteration }}</td>
                    <td>{{ $student['name'] }}</td>
                    <td class="matric">{{ $student['matric'] }}</td>
                    @if ($showDepartment)
                        <td>{{ $student['department'] }}</td>
                    @endif
                    @foreach (range(1, $assessments) as $n)
                        <td class="score"></td>
                    @endforeach
                    <td class="score"></td>
                </tr>
            @empty
                <tr><td colspan="{{ 4 + $assessments + ($showDepartment ? 1 : 0) }}" class="empty">No approved students for this course.</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.partials.course-sheet-footer')
</body>
</html>
