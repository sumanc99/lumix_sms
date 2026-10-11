<x-filament-panels::page>
    @php($cardsByProgramme = $this->getCardsByProgramme())

    @if ($cardsByProgramme->isEmpty())
        <x-filament::section>
            {{ $this->getEmptyMessage() }}
        </x-filament::section>
    @else
        @foreach ([
            ['type' => 'degree', 'heading' => 'Degree', 'color' => 'info', 'icon' => 'heroicon-o-academic-cap'],
            ['type' => 'diploma', 'heading' => 'Diploma', 'color' => 'warning', 'icon' => 'heroicon-o-book-open'],
            ['type' => 'elective', 'heading' => 'Electives', 'color' => 'success', 'icon' => 'heroicon-o-squares-plus'],
            ['type' => 'none', 'heading' => 'No programme set', 'color' => 'gray', 'icon' => 'heroicon-o-question-mark-circle'],
        ] as $section)
            @php($cards = $cardsByProgramme->get($section['type'], collect()))

            @continue($cards->isEmpty())

            <x-filament::section :heading="$section['heading'].' ('.$cards->count().')'" :icon="$section['icon']" :icon-color="$section['color']">
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 1rem;">
                    @foreach ($cards as $card)
                        @include('filament.drilldown.partials.card', ['card' => $card])
                    @endforeach
                </div>
            </x-filament::section>
        @endforeach
    @endif
</x-filament-panels::page>
