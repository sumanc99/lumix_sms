<x-filament-panels::page>
    @php($levels = $this->getLevels())

    @if ($levels->isEmpty())
        <x-filament::section>
            This department has no students yet.
        </x-filament::section>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr)); gap: 1rem;">
            @foreach ($levels as $level)
                <a
                    href="{{ \App\Filament\Staff\Resources\Students\StudentResource::getListUrl($this->departmentId, $level['code']) }}"
                    style="display: block; text-decoration: none; color: inherit;"
                >
                    <x-filament::section>
                        <div style="font-weight: 700;">{{ $level['label'] }}</div>
                        <div style="margin-top: 0.25rem;">
                            <span style="font-size: 1.5rem; font-weight: 600;">{{ number_format($level['count']) }}</span>
                            {{ \Illuminate\Support\Str::plural('Student', $level['count']) }}
                        </div>
                    </x-filament::section>
                </a>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
