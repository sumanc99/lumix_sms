<x-filament-panels::page>
    @php($faculties = $this->getFaculties())

    @if ($faculties->isEmpty())
        <x-filament::section>
            No faculties have been added to your school yet.
        </x-filament::section>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 1rem;">
            @foreach ($faculties as $faculty)
                <a
                    href="{{ \App\Filament\Resources\Departments\DepartmentResource::getListUrl($faculty->getKey()) }}"
                    style="display: block; text-decoration: none; color: inherit;"
                >
                    <x-filament::section>
                        <div style="font-weight: 700;">{{ $faculty->name }}</div>
                        <div style="margin-top: 0.75rem;">
                            <span style="font-size: 1.5rem; font-weight: 600;">{{ number_format($faculty->departments_count) }}</span>
                            {{ \Illuminate\Support\Str::plural('Department', $faculty->departments_count) }}
                        </div>
                    </x-filament::section>
                </a>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
