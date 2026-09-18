<x-filament-panels::page>
    @php($departments = $this->getDepartments())
    @php($unassigned = $this->getUnassignedCount())

    @if ($departments->isEmpty() && $unassigned === 0)
        <x-filament::section>
            No departments have been added to your school yet.
        </x-filament::section>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 1rem;">
            @foreach ($departments as $department)
                <a
                    href="{{ \App\Filament\Resources\Users\UserResource::getListUrl($department->getKey()) }}"
                    style="display: block; text-decoration: none; color: inherit;"
                >
                    <x-filament::section>
                        <div style="font-weight: 700;">{{ $department->name }}</div>
                        @if ($department->faculty)
                            <div style="font-size: 0.875rem; opacity: 0.7;">{{ $department->faculty->name }}</div>
                        @endif
                        <div style="margin-top: 0.75rem;">
                            <span style="font-size: 1.5rem; font-weight: 600;">{{ number_format($department->users_count) }}</span>
                            {{ $department->users_count === 1 ? 'Staff' : 'Staffs' }}
                        </div>
                    </x-filament::section>
                </a>
            @endforeach

            @if ($unassigned > 0)
                <a
                    href="{{ \App\Filament\Resources\Users\UserResource::getListUrl(null) }}"
                    style="display: block; text-decoration: none; color: inherit;"
                >
                    <x-filament::section>
                        <div style="font-weight: 700;">No department</div>
                        <div style="margin-top: 0.75rem;">
                            <span style="font-size: 1.5rem; font-weight: 600;">{{ number_format($unassigned) }}</span>
                            {{ $unassigned === 1 ? 'Staff' : 'Staffs' }}
                        </div>
                    </x-filament::section>
                </a>
            @endif
        </div>
    @endif
</x-filament-panels::page>
