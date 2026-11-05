<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Academic record - {{ $student['name'] }}</title>
    <style>
        @page { margin: 34px 38px 54px 38px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #111; }
        .header { text-align: center; }
        .header img { max-height: 70px; max-width: 180px; }
        .school-name { margin: 6px 0 0; font-size: 17px; font-weight: bold; }
        .rule { border: 0; border-top: 2px solid #111; margin: 10px 0; }
        .title { text-align: center; margin: 0 0 10px; font-size: 13px; font-weight: bold; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; }
        .info th { text-align: left; width: 18%; padding: 3px 6px; background: #eee; border: 1px solid #999; }
        .info td { padding: 3px 6px; border: 1px solid #999; }
        h3 { font-size: 10.5px; margin: 14px 0 4px; padding: 4px 6px; background: #e8e8e8; border-left: 3px solid #333; }
        .provisional { color: #a00; font-weight: bold; font-size: 8.5px; }
        .courses, .totals { table-layout: fixed; }
        .courses th, .courses td { border: 1px solid #888; padding: 3px 5px; }
        .courses th { background: #f0f0f0; text-align: left; font-size: 8.5px; }
        .num { text-align: center; }
        .fail { color: #a00; font-weight: bold; }
        .totals td { border: 1px solid #888; padding: 3px 5px; text-align: center; background: #fafafa; }
        .totals th { border: 1px solid #888; padding: 3px 5px; background: #f0f0f0; font-size: 8.5px; }
        .note { font-size: 8px; color: #555; margin-top: 3px; }
        .standing { margin-top: 14px; }
        .standing td { border: 1px solid #333; padding: 5px 8px; font-size: 10px; }
        .footer { position: fixed; bottom: -38px; left: 0; width: 100%; font-size: 8px; color: #555; }
        .footer td { border: 0; padding: 0; }
        .footer .right { text-align: right; }
        .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="footer">
        <table><tr>
            <td>{{ $schoolName }} &middot; {{ $student['matric'] }} &middot; {{ $student['name'] }}</td>
            <td class="right">Printed {{ $printedOn }} &middot; Page <span class="page"></span></td>
        </tr></table>
    </div>

    <div class="header">
        @if ($logo)
            <img src="{{ $logo }}" alt="">
        @endif
        <p class="school-name">{{ $schoolName }}</p>
    </div>
    <hr class="rule">
    <p class="title">Cumulative Academic Record</p>

    <table class="info">
        <tr><th>Name</th><td>{{ $student['name'] }}</td><th>Matric Number</th><td>{{ $student['matric'] }}</td></tr>
        <tr><th>Department</th><td>{{ $student['department'] }}</td><th>Current Level</th><td>{{ $student['level'] ?? '—' }}</td></tr>
        <tr><th>Entry</th><td>{{ $student['entry'] }}</td><th>Status</th><td>{{ $student['status'] }}</td></tr>
    </table>

    @if ($opening)
        <h3>Brought forward from before Lumix (opening balance)</h3>
        <table class="totals">
            <tr><th>CTCR</th><th>CTCE</th><th>CTGP</th><th>CGPA</th><th>Failed and not yet passed</th></tr>
            <tr><td>{{ $opening['ctcr'] }}</td><td>{{ $opening['ctce'] }}</td><td>{{ $opening['ctgp'] }}</td><td><strong>{{ $opening['cgpa'] }}</strong></td><td>{{ implode(', ', $opening['outstanding']) ?: 'None' }}</td></tr>
        </table>
    @endif

    @forelse ($semesters as $semester)
        <h3>
            {{ $semester['session'] }} &middot; {{ $semester['level'] }}
            @unless ($semester['final'])
                <span class="provisional">&nbsp;PROVISIONAL ({{ strtoupper($semester['status']) }})</span>
            @endunless
        </h3>
        <table class="courses">
            <colgroup><col style="width: 15%"><col style="width: 45%"><col style="width: 10%"><col style="width: 10%"><col style="width: 10%"><col style="width: 10%"></colgroup>
            <tr><th>Code</th><th>Title</th><th class="num">Units</th><th class="num">Score</th><th class="num">Grade</th><th class="num">Grade point</th></tr>
            @foreach ($semester['courses'] as $course)
                <tr>
                    <td>{{ $course['code'] }}{{ $course['carryover'] ? ' *' : '' }}</td>
                    <td>{{ $course['title'] }}</td>
                    <td class="num">{{ $course['units'] }}</td>
                    <td class="num">{{ $course['score'] }}</td>
                    <td class="num {{ $course['pass'] ? '' : 'fail' }}">{{ $course['grade'] }}</td>
                    <td class="num">{{ $course['point'] }}</td>
                </tr>
            @endforeach
        </table>
        <table class="totals">
            <tr><th>TCR</th><th>TCE</th><th>TGP</th><th>GPA</th><th>CTCR</th><th>CTCE</th><th>CTGP</th><th>CGPA</th><th>Standing</th></tr>
            <tr>
                <td>{{ $semester['tcr'] }}</td><td>{{ $semester['tce'] }}</td><td>{{ $semester['tgp'] }}</td><td><strong>{{ $semester['gpa'] ?? '–' }}</strong></td>
                <td>{{ $semester['ctcr'] }}</td><td>{{ $semester['ctce'] }}</td><td>{{ $semester['ctgp'] }}</td><td><strong>{{ $semester['cgpa'] ?? '–' }}{{ $semester['restated'] ? ' †' : '' }}</strong></td>
                <td>{{ $semester['standing'] ?? '—' }}</td>
            </tr>
        </table>
    @empty
        <p class="note">No results have been compiled for this student yet.</p>
    @endforelse

    <table class="standing">
        <tr>
            <td><strong>CGPA now:</strong> {{ $now['cgpa'] ?? '—' }}</td>
            <td><strong>Class:</strong> {{ $now['class'] ?? '—' }}</td>
            <td><strong>Outstanding:</strong> {{ implode(', ', $now['outstanding']) ?: 'None' }}</td>
        </tr>
    </table>
    <p class="note">* carryover. † cumulative figures restated after an earlier change. CTCR/CTCE/CTGP are cumulative units registered / earned and grade points, opening balance included. The class shown is where the CGPA falls now, not an award.</p>
</body>
</html>
