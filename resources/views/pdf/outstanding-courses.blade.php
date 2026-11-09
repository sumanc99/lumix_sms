<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} - {{ $department }} {{ $level }} {{ $year }}</title>
    <style>
        @page { margin: 26px 24px 44px 24px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111; }
        .header { text-align: center; }
        .header img { max-height: 60px; max-width: 160px; }
        .school-name { margin: 4px 0 0; font-size: 15px; font-weight: bold; }
        .rule { border: 0; border-top: 2px solid #111; margin: 8px 0 8px; }
        .title { text-align: center; margin: 0 0 2px; font-size: 12px; font-weight: bold; text-transform: uppercase; }
        .subtitle { text-align: center; margin: 0 0 8px; font-size: 9px; color: #333; }
        .provisional { text-align: center; margin: 0 0 8px; font-size: 10px; font-weight: bold; color: #a00; letter-spacing: 1px; }
        table.sheet { width: 100%; border-collapse: collapse; }
        .sheet th, .sheet td { border: 1px solid #666; padding: 2px 3px; text-align: center; }
        .sheet th { background: #e8e8e8; font-size: 7.5px; }
        .sheet td.left, .sheet th.left { text-align: left; }
        .sheet tr:nth-child(even) td { background: #f6f6f6; }
        .fail { color: #a00; font-weight: bold; }
        .group { background: #d8d8d8 !important; }
        .strong { font-weight: bold; }
        .units { font-weight: normal; color: #444; }
        .key { margin-top: 8px; font-size: 7.5px; color: #333; }
        .summary { margin-top: 6px; font-size: 8.5px; }
        .signatures { margin-top: 26px; width: 100%; }
        .signatures td { width: 33%; padding-top: 22px; border-top: 1px solid #111; text-align: center; font-size: 8.5px; }
        .signatures td.gap { border: 0; width: 5%; }
        .footer { position: fixed; bottom: -30px; left: 0; width: 100%; font-size: 7.5px; color: #555; }
        .footer table { width: 100%; border: 0; }
        .footer td { border: 0; padding: 0; }
        .footer .right { text-align: right; }
        .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="footer">
        <table><tr>
            <td>{{ $schoolName }} &middot; {{ $department }} &middot; {{ $level }} &middot; {{ $year }} &middot; {{ $policy }}</td>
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
    <p class="subtitle">{{ $department }} &middot; {{ $level }} &middot; {{ $year }} academic year</p>
    @unless ($isFinal)
        <p class="provisional">PROVISIONAL &mdash; {{ $undecided }} NOT YET DECIDED</p>
    @endunless

    <table class="sheet">
        <thead>
            <tr>
                <th>S/N</th>
                <th class="left">Matric Number</th>
                <th class="left">Name</th>
                <th class="left">Failed this year</th>
                <th class="left">Outstanding</th>
                <th>Units</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="left">{{ $row['matric'] }}</td>
                    <td class="left">{{ $row['name'] }}</td>
                    <td class="left">{{ implode(', ', $row['failed']) ?: '–' }}</td>
                    <td class="left fail">{{ implode(', ', $row['outstanding']) ?: 'None' }}</td>
                    <td class="strong">{{ $row['outstandingUnits'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No student failed a course this year or has one outstanding.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($courses->isNotEmpty())
        <p class="title" style="margin-top: 14px;">Outstanding by course</p>
        <table class="sheet">
            <thead>
                <tr><th class="left">Course</th><th>Units</th><th>Students owing it</th><th>Of them, from before Lumix</th></tr>
            </thead>
            <tbody>
                @foreach ($courses as $course)
                    <tr>
                        <td class="left">{{ $course['code'] }}</td>
                        <td>{{ $course['units'] }}</td>
                        <td class="strong">{{ $course['students'] }}</td>
                        <td>{{ $course['beforeLumix'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="key">
        Failed this year = courses failed in the year's semesters (grade in brackets), even if passed again later in the year.
        Outstanding = failed and not yet passed on the whole record; † = brought in from before Lumix.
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
