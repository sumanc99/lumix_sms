<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} - {{ $department }} {{ $level }} {{ $session }}</title>
    <style>
        @page { margin: 26px 24px 44px 24px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111; }
        .header { text-align: center; }
        .header img { max-height: 60px; max-width: 160px; }
        .school-name { margin: 4px 0 0; font-size: 17px; font-weight: bold; }
        .rule { border: 0; border-top: 2px solid #111; margin: 8px 0 8px; }
        .title { text-align: center; margin: 0 0 2px; font-size: 14px; font-weight: bold; text-transform: uppercase; }
        .subtitle { text-align: center; margin: 0 0 8px; font-size: 11px; color: #333; }
        .provisional { text-align: center; margin: 0 0 8px; font-size: 11px; font-weight: bold; color: #a00; letter-spacing: 1px; }
        table.sheet { width: 100%; border-collapse: collapse; }
        .sheet th, .sheet td { border: 1px solid #666; padding: 3px 4px; text-align: center; }
        .sheet th { background: #e8e8e8; font-size: 9.5px; }
        .sheet td.left, .sheet th.left { text-align: left; }
        .sheet tr:nth-child(even) td { background: #f6f6f6; }
        .fail { color: #a00; font-weight: bold; }
        .group { background: #d8d8d8 !important; }
        .strong { font-weight: bold; }
        .units { font-weight: normal; color: #444; }
        .key { margin-top: 8px; font-size: 9px; color: #333; }
        .summary { margin-top: 6px; font-size: 10.5px; }
        .signatures { margin-top: 26px; width: 100%; }
        .signatures td { width: 33%; padding-top: 22px; border-top: 1px solid #111; text-align: center; font-size: 10.5px; }
        .signatures td.gap { border: 0; width: 5%; }
        .footer { position: fixed; bottom: -30px; left: 0; width: 100%; font-size: 8.5px; color: #555; }
        .footer table { width: 100%; border: 0; }
        .footer td { border: 0; padding: 0; }
        .footer .right { text-align: right; }
        .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="footer">
        <table><tr>
            <td>{{ $schoolName }} &middot; {{ $department }} &middot; {{ $level }} &middot; {{ $session }} &middot; {{ $policy }}</td>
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

    <p class="title">{{ $title }}</p>
    <p class="subtitle">{{ $department }} &middot; {{ $level }} &middot; {{ $session }}</p>
    @unless ($isFinal)
        <p class="provisional">PROVISIONAL &mdash; {{ strtoupper($status) }}, NOT YET FINALIZED</p>
    @endunless

    <table class="sheet">
        <thead>
            <tr>
                <th rowspan="2">S/N</th>
                <th rowspan="2" class="left">Matric Number</th>
                <th rowspan="2" class="left">Name</th>
                @if ($courses->isNotEmpty())
                    <th colspan="{{ $courses->count() }}" class="group">Courses (score / grade)</th>
                @endif
                <th colspan="5" class="group">This semester</th>
                <th colspan="4" class="group">Cumulative</th>
                <th rowspan="2">Remark</th>
            </tr>
            <tr>
                @foreach ($courses as $course)
                    <th>{{ $course['code'] }}<br><span class="units">{{ $course['units'] }} u</span></th>
                @endforeach
                <th>TCR</th><th>TCE</th><th>TCF</th><th>TGP</th><th>GPA</th>
                <th>CTCR</th><th>CTCE</th><th>CTGP</th><th>CGPA</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="left">{{ $row['matric'] }}</td>
                    <td class="left">{{ $row['name'] }}</td>
                    @foreach ($courses as $course)
                        @php($grade = $row['grades'][$course['code']] ?? null)
                        <td class="{{ $grade && ! $grade['pass'] ? 'fail' : '' }}">
                            @if ($grade)
                                {{ $grade['score'] }} {{ $grade['grade'] }}{{ $grade['carryover'] ? '*' : '' }}
                            @else
                                &ndash;
                            @endif
                        </td>
                    @endforeach
                    <td>{{ $row['tcr'] }}</td><td>{{ $row['tce'] }}</td><td>{{ $row['tcf'] }}</td><td>{{ $row['tgp'] }}</td>
                    <td class="strong">{{ $row['gpa'] ?? '–' }}</td>
                    <td>{{ $row['ctcr'] }}</td><td>{{ $row['ctce'] }}</td><td>{{ $row['ctgp'] }}</td>
                    <td class="strong">{{ $row['cgpa'] ?? '–' }}{{ $row['restated'] ? '†' : '' }}</td>
                    <td class="left">{{ $row['outstanding'] ? 'RPT: '.implode(', ', $row['outstanding']) : 'Pass' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ 15 + $courses->count() }}">No results in this batch.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="summary">
        {{ $summary['students'] }} student(s) &middot; average GPA {{ $summary['averageGpa'] ?? '–' }} &middot; {{ $summary['passedAll'] }} passed every course this semester
    </p>
    <p class="key">
        Key: score / grade per course; red = fail; * = carryover; – = not taken. TCR/TCE/TCF = units registered / earned / failed this semester; TGP = grade points; CTCR/CTCE/CTGP = cumulative.
        † = cumulative figures restated after an earlier change. RPT = courses to repeat: failed and not yet passed, including courses brought in from before Lumix.
        @foreach ($courses as $course) {{ $course['code'] }}: {{ $course['title'] }} ({{ $course['units'] }} u){{ $loop->last ? '.' : ';' }} @endforeach
    </p>

    <table class="signatures">
        <tr>
            <td>Exam Officer</td><td class="gap"></td>
            <td>Head of Department</td><td class="gap"></td>
            <td>Dean / Registrar</td>
        </tr>
    </table>
</body>
</html>
