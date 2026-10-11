<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $studentName }} - approved courses - {{ $academicYear }}</title>
    <style>
        @page { margin: 26px 36px 45px 36px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #111; }
        .header { text-align: center; }
        .header img { max-height: 60px; max-width: 160px; }
        .school-name { margin: 5px 0 0; font-size: 17px; font-weight: bold; letter-spacing: 0.5px; }
        .rule { border: 0; border-top: 2px solid #111; margin: 8px 0 10px; }
        .title { text-align: center; margin: 0 0 8px; font-size: 13px; font-weight: bold; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #555; padding: 3px 6px; text-align: left; }
        th { background: #e8e8e8; font-size: 9px; text-transform: uppercase; }
        .info { margin-bottom: 10px; }
        .info th { width: 18%; background: #f1f1f1; text-transform: none; font-size: 9.5px; }
        .info td { width: 32%; }
        .semester { margin-top: 12px; page-break-inside: avoid; }
        .semester-heading { font-size: 11px; font-weight: bold; text-transform: uppercase; margin: 0 0 4px; padding-bottom: 3px; border-bottom: 1px solid #555; }
        .courses tbody tr:nth-child(even) td { background: #f7f7f7; }
        .sn { width: 40px; text-align: center; }
        .code { width: 85px; }
        .units { width: 62px; text-align: center; }
        .type { width: 75px; }
        .total td { font-weight: bold; background: #e8e8e8; }
        .not-approved { text-align: center; padding: 10px; color: #555; border: 1px dashed #999; }
        .note { margin: 6px 0 0; font-size: 9px; color: #444; }
        .signature { margin-top: 20px; page-break-inside: avoid; }
        .signature-line { margin: 0; width: 220px; font-size: 13px; letter-spacing: 1px; }
        .signature-caption { margin: 2px 0 0; font-size: 9px; color: #444; }
        .footer { position: fixed; bottom: -30px; left: 0; width: 100%; font-size: 8px; color: #555; }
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

    <p class="title">Course Registration Record</p>

    <table class="info">
        <tr>
            <th>Student Name</th><td>{{ $studentName }}</td>
            <th>Matric Number</th><td>{{ $matricNumber }}</td>
        </tr>
        <tr>
            <th>Faculty</th><td>{{ $faculty }}</td>
            <th>Department</th><td>{{ $department }}</td>
        </tr>
        <tr>
            <th>Level</th><td>{{ $level }}</td>
            <th>Academic Year</th><td>{{ $academicYear }}</td>
        </tr>
    </table>

    @foreach ($semesters as $semester)
        <div class="semester">
            <p class="semester-heading">{{ $semester['label'] }} &middot; {{ $semester['sessionName'] }}</p>

            @if (! $semester['approved'])
                <p class="not-approved">Not yet approved for this semester.</p>
            @else
                <table class="courses">
                    <thead>
                        <tr>
                            <th class="sn">S/N</th>
                            <th class="code">Course Code</th>
                            <th>Course Title</th>
                            <th class="units">Credit Unit</th>
                            <th class="type">Type</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($semester['courses'] as $course)
                            <tr>
                                <td class="sn">{{ $loop->iteration }}</td>
                                <td class="code">{{ $course['code'] }}</td>
                                <td>{{ $course['title'] }}</td>
                                <td class="units">{{ $course['units'] }}</td>
                                <td class="type">{{ $course['type'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" style="text-align: center; padding: 16px; color: #555;">No approved courses.</td></tr>
                        @endforelse
                        <tr class="total">
                            <td colspan="3" style="text-align: right;">Total Credit Units</td>
                            <td class="units">{{ $semester['totalUnits'] }}</td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            @endif
        </div>
    @endforeach

    <p class="note">Only courses approved for a semester are listed; a semester not yet approved shows no courses.</p>

    {{-- One signature space for the whole document, for the department's HOD to sign by hand. --}}
    <div class="signature">
        <p class="signature-line">____________________________</p>
        <p class="signature-caption">Head of Department</p>

        <p class="signature-line" style="margin-top: 12px;">____________________________</p>
        <p class="signature-caption">Date</p>
    </div>

    <div class="footer">
        <table>
            <tr>
                <td>{{ $schoolName }} &middot; {{ $studentName }} &middot; {{ $matricNumber }}</td>
                <td class="right">Printed {{ $printedOn }} &middot; Page <span class="page"></span></td>
            </tr>
        </table>
    </div>
</body>
</html>
