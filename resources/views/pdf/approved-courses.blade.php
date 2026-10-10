<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $studentName }} - approved courses - {{ $session }}</title>
    <style>
        @page { margin: 40px 45px 60px 45px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #111; }
        .header { text-align: center; }
        .header img { max-height: 90px; max-width: 200px; }
        .school-name { margin: 8px 0 0; font-size: 20px; font-weight: bold; letter-spacing: 0.5px; }
        .rule { border: 0; border-top: 2px solid #111; margin: 14px 0 16px; }
        .title { text-align: center; margin: 0 0 14px; font-size: 15px; font-weight: bold; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #555; padding: 6px 8px; text-align: left; }
        th { background: #e8e8e8; font-size: 10.5px; text-transform: uppercase; }
        .info { margin-bottom: 18px; }
        .info th { width: 18%; background: #f1f1f1; text-transform: none; font-size: 11px; }
        .info td { width: 32%; }
        .courses tbody tr:nth-child(even) td { background: #f7f7f7; }
        .sn { width: 40px; text-align: center; }
        .code { width: 85px; }
        .units { width: 62px; text-align: center; }
        .type { width: 75px; }
        .total td { font-weight: bold; background: #e8e8e8; }
        .empty { text-align: center; padding: 16px; color: #555; }
        .note { margin: 8px 0 0; font-size: 10px; color: #444; }
        .signature { margin-top: 34px; page-break-inside: avoid; }
        .signature table { width: 260px; }
        .signature th { text-align: center; }
        .signature-space { height: 70px; padding: 0; text-align: center; vertical-align: middle; }
        .signature-space img { max-height: 64px; max-width: 240px; }
        .signature td.line { height: 20px; border-top: 0; }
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
            <th>Session</th><td>{{ $session }}</td>
        </tr>
        <tr>
            <th>Semester</th><td>{{ $semester }}</td>
            <th>Approved On</th><td>{{ $approvedOn }}</td>
        </tr>
    </table>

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
            @forelse ($courses as $course)
                <tr>
                    <td class="sn">{{ $loop->iteration }}</td>
                    <td class="code">{{ $course['code'] }}</td>
                    <td>{{ $course['title'] }}</td>
                    <td class="units">{{ $course['units'] }}</td>
                    <td class="type">{{ $course['type'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">No approved courses.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="3" style="text-align: right;">Total Credit Units</td>
                <td class="units">{{ $totalUnits }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <p class="note">Only courses approved for this session are listed.</p>

    {{-- Signature area. Shows the approving Admin's stored signature image when one is supplied ($signatureImage); otherwise the space stays blank for signing by hand. --}}
    <div class="signature">
        <table>
            <tr><th>Approved By</th></tr>
            <tr>
                <td class="signature-space">
                    @if ($signatureImage)
                        <img src="{{ $signatureImage }}" alt="">
                    @endif
                </td>
            </tr>
            <tr><td class="line">Name: {{ $approverName ?? '' }}</td></tr>
            <tr><td class="line">Date:</td></tr>
        </table>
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
