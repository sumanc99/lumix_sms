<x-filament-panels::page>
    @php($cards = $this->getCards())

    @if ($cards->isEmpty())
        <x-filament::section>
            {{ $this->getEmptyMessage() }}
        </x-filament::section>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 1rem;">
            @foreach ($cards as $card)
                <a href="{{ $card['url'] }}" style="display: block; text-decoration: none; color: inherit;">
                    <x-filament::section>
                        <div style="font-weight: 700;">{{ $card['title'] }}</div>
                        @if ($card['subtitle'])
                            <div style="font-size: 0.875rem; opacity: 0.7;">{{ $card['subtitle'] }}</div>
                        @endif
                        <div style="margin-top: 0.75rem;">
                            <span style="font-size: 1.5rem; font-weight: 600;">{{ number_format($card['count']) }}</span>
                            {{ \Illuminate\Support\Str::plural($card['unit'], $card['count']) }}
                        </div>
                        @if ($card['badge'])
                            <div style="margin-top: 0.5rem;">
                                <x-filament::badge color="warning">{{ $card['badge'] }}</x-filament::badge>
                            </div>
                        @endif
                    </x-filament::section>
                </a>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
