<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Attendance sheet - {{ $courseCode }} - {{ $session }}</title>
    <style>
@include('pdf.partials.course-sheet-styles')
        .date { width: 34px; }
        .total { width: 44px; text-align: center; }
    </style>
</head>
<body>
    @php($sheetTitle = 'Attendance Sheet')
    @include('pdf.partials.course-sheet-header')

    <table class="grid">
        <thead>
            <tr>
                <th class="sn" rowspan="2">S/N</th>
                <th rowspan="2">Student Name</th>
                <th class="matric" rowspan="2">Matric Number</th>
                @if ($showDepartment)
                    <th rowspan="2">Department</th>
                @endif
                <th colspan="{{ $dates }}" style="text-align: center;">Attendance (write the date, then mark P or A)</th>
                <th class="total" rowspan="2">Total</th>
            </tr>
            <tr>
                @foreach (range(1, $dates) as $n)
                    <th class="date mark">{{ $n }}<br>&nbsp;</th>
                @endforeach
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
                    @foreach (range(1, $dates) as $n)
                        <td class="date"></td>
                    @endforeach
                    <td class="total"></td>
                </tr>
            @empty
                <tr><td colspan="{{ 4 + $dates + ($showDepartment ? 1 : 0) }}" class="empty">No approved students for this course.</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.partials.course-sheet-footer')
</body>
</html>
