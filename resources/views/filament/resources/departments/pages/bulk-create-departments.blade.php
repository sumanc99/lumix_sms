<x-filament-panels::page>
    @if ($hasProcessed)
        <div class="mb-6 space-y-4">
            @if (count($created))
                <div class="rounded-lg border border-success-300 bg-success-50 p-4 dark:border-success-800 dark:bg-success-950">
                    <p class="font-medium text-success-700 dark:text-success-300">{{ count($created) }} department(s) created successfully:</p>
                    <ul class="mt-2 list-inside list-disc text-sm text-success-700 dark:text-success-300">
                        @foreach ($created as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (count($failed))
                <div class="rounded-lg border border-danger-300 bg-danger-50 p-4 dark:border-danger-800 dark:bg-danger-950">
                    <p class="font-medium text-danger-700 dark:text-danger-300">{{ count($failed) }} row(s) failed:</p>
                    <ul class="mt-2 list-inside list-disc text-sm text-danger-700 dark:text-danger-300">
                        @foreach ($failed as $reason)
                            <li>{{ $reason }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endif

    {{ $this->form }}
</x-filament-panels::page>
