<x-filament-panels::page>
    @php($departments = $this->getDepartments())

    @if ($departments->isEmpty())
        <x-filament::section>
            There are no students to show yet.
        </x-filament::section>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 1rem;">
            @foreach ($departments as $row)
                <a
                    href="{{ \App\Filament\Staff\Resources\Students\StudentResource::getUrl('levels', ['department' => $row['department']->getKey()]) }}"
                    style="display: block; text-decoration: none; color: inherit;"
                >
                    <x-filament::section>
                        <div style="font-weight: 700;">{{ $row['department']->name }}</div>
                        @if ($row['department']->faculty)
                            <div style="font-size: 0.875rem; opacity: 0.7;">{{ $row['department']->faculty->name }}</div>
                        @endif
                        <div style="margin-top: 0.75rem;">
                            <span style="font-size: 1.5rem; font-weight: 600;">{{ number_format($row['count']) }}</span>
                            {{ \Illuminate\Support\Str::plural('Student', $row['count']) }}
                        </div>
                    </x-filament::section>
                </a>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
