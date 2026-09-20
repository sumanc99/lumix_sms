<div class="space-y-2 text-sm">
    @forelse ($events as $event)
        <div class="flex items-baseline justify-between gap-4 border-b border-gray-100 pb-1 dark:border-white/10">
            <span @class(['font-medium text-danger-600 dark:text-danger-400' => $event['counted']])>{{ $event['label'] }}@if ($event['counted']) (counted)@endif</span>
            <span class="shrink-0 text-gray-500">{{ $event['time'] }}</span>
        </div>
    @empty
        <p class="text-gray-500">Nothing recorded.</p>
    @endforelse
</div>
