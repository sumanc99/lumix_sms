<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: 0.75rem;">
    @foreach ($levels as $level)
        <x-filament::section compact>
            <div style="font-weight: 700;">{{ $level['label'] }}</div>
            <div style="margin-top: 0.25rem;">
                <span style="font-size: 1.5rem; font-weight: 600;">{{ number_format($level['count']) }}</span>
                {{ \Illuminate\Support\Str::plural('Student', $level['count']) }}
            </div>
        </x-filament::section>
    @endforeach
</div>

<p style="margin-top: 1rem; font-size: 0.875rem; font-weight: 600;">
    Total: {{ number_format(collect($levels)->sum('count')) }} {{ \Illuminate\Support\Str::plural('student', collect($levels)->sum('count')) }}
</p>
