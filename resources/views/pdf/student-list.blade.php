<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $departmentName }} - {{ $levelName }} student list</title>
    <style>
        @page { margin: 40px 45px 60px 45px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #111; }
        .header { text-align: center; }
        .header img { max-height: 90px; max-width: 200px; }
        .school-name { margin: 8px 0 0; font-size: 20px; font-weight: bold; letter-spacing: 0.5px; }
        .rule { border: 0; border-top: 2px solid #111; margin: 14px 0 16px; }
        .title { text-align: center; margin: 0 0 4px; font-size: 15px; font-weight: bold; text-transform: uppercase; }
        .subtitle { text-align: center; margin: 0 0 18px; font-size: 11px; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #555; padding: 6px 8px; text-align: left; }
        th { background: #e8e8e8; font-size: 10.5px; text-transform: uppercase; }
        tr:nth-child(even) td { background: #f7f7f7; }
        .sn { width: 42px; text-align: center; }
        .matric { width: 150px; }
        .empty { text-align: center; padding: 18px; color: #555; }
        .footer { position: fixed; bottom: -35px; left: 0; width: 100%; font-size: 9px; color: #555; }
        .footer table { border: 0; }
        .footer td { border: 0; padding: 0; background: none; }
        .footer .right { text-align: right; }
        .page:after { content: counter(page); }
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

    <p class="title">Department of {{ $departmentName }}</p>
    <p class="subtitle">{{ $levelName }} Student List &middot; {{ $students->count() }} {{ \Illuminate\Support\Str::plural('student', $students->count()) }}</p>

    <table>
        <thead>
            <tr>
                <th class="sn">S/N</th>
                <th>Student Name</th>
                <th class="matric">Matric Number</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($students as $student)
                <tr>
                    <td class="sn">{{ $loop->iteration }}</td>
                    <td>{{ $student->name }}</td>
                    <td class="matric">{{ $student->matric_number }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty">No students in this level.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        <table>
            <tr>
                <td>{{ $schoolName }} &middot; {{ $departmentName }} &middot; {{ $levelName }}</td>
                <td class="right">Printed {{ $printedOn }} &middot; Page <span class="page"></span></td>
            </tr>
        </table>
    </div>
</body>
</html>
