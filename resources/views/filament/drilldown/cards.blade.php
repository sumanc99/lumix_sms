<x-filament-panels::page>
    @php($cards = $this->getCards())

    @if ($cards->isEmpty())
        <x-filament::section>
            {{ $this->getEmptyMessage() }}
        </x-filament::section>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 1rem;">
            @foreach ($cards as $card)
                @include('filament.drilldown.partials.card', ['card' => $card])
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
