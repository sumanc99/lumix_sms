<a
    href="{{ \App\Filament\Resources\Students\StudentResource::getUrl('levels', ['department' => $department->getKey()]) }}"
    style="display: block; text-decoration: none; color: inherit;"
>
    <x-filament::section>
        <div style="font-weight: 700;">{{ $department->name }}</div>
        @if ($department->faculty)
            <div style="font-size: 0.875rem; opacity: 0.7;">{{ $department->faculty->name }}</div>
        @endif
        <div style="margin-top: 0.75rem;">
            <span style="font-size: 1.5rem; font-weight: 600;">{{ number_format($department->students_count) }}</span>
            {{ \Illuminate\Support\Str::plural('Student', $department->students_count) }}
        </div>
    </x-filament::section>
</a>
