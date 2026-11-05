<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">Save</x-filament::button>
        </div>
    </form>

    <x-filament::section heading="Changes">
        @php($changes = $this->getChanges())

        @if ($changes->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">No changes yet: the defaults apply (the Admin and the Exam Officer can both finalize and reopen; same-person warning on; self-approved fail-to-pass off).</p>
        @else
            <ul class="divide-y divide-gray-200 text-sm dark:divide-white/10">
                @foreach ($changes as $change)
                    <li class="py-2">
                        <span class="font-medium">{{ \App\Filament\Pages\ResultWorkflowSettings::settingLabel($change->setting) }}</span>:
                        {{ \App\Filament\Pages\ResultWorkflowSettings::describe($change->setting, $change->old_value) }}
                        &rarr; {{ \App\Filament\Pages\ResultWorkflowSettings::describe($change->setting, $change->new_value) }}
                        <span class="text-gray-500 dark:text-gray-400">&middot; {{ $change->changed_by }}, {{ $change->changed_at->format('j M Y, H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-panels::page>
