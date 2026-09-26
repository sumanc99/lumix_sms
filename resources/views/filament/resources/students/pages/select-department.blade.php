<x-filament-panels::page>
    @php($departmentsByProgramme = $this->getDepartmentsByProgramme())

    @if ($departmentsByProgramme->isEmpty())
        <x-filament::section>
            No departments have been added to your school yet.
        </x-filament::section>
    @else
        @foreach ([
            ['type' => 'degree', 'heading' => 'Degree', 'color' => 'info', 'icon' => 'heroicon-o-academic-cap'],
            ['type' => 'diploma', 'heading' => 'Diploma', 'color' => 'warning', 'icon' => 'heroicon-o-book-open'],
            ['type' => '', 'heading' => 'No programme set', 'color' => 'gray', 'icon' => 'heroicon-o-question-mark-circle'],
        ] as $section)
            @php($departments = $departmentsByProgramme->get($section['type'], collect()))

            @continue($departments->isEmpty())

            <x-filament::section :heading="$section['heading'].' ('.$departments->count().')'" :icon="$section['icon']" :icon-color="$section['color']">
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 1rem;">
                    @foreach ($departments as $department)
                        @include('filament.resources.students.partials.department-card', ['department' => $department])
                    @endforeach
                </div>
            </x-filament::section>
        @endforeach
    @endif
</x-filament-panels::page>
